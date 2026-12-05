<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\SiteOwner;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\AgentService;
use App\Services\ApiTokenService;
use App\Services\AuthorizationService;
use App\Services\UserAccountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class IdentityManagementController extends Controller
{
    public function __construct(
        private readonly UserAccountService $users,
        private readonly AgentService $agents,
        private readonly AccessManagementService $access,
        private readonly ApiTokenService $tokens,
    ) {}

    public function users(): JsonResponse
    {
        return response()->json(['users' => User::query()->with('ownerRecord:id,user_id')->with('twoFactorAuthentication:id,user_id,enabled_at')->with('roles:id,name,slug')
            ->withCount('apiTokens')->orderByDesc('id')->paginate(25)]);
    }

    public function agents(): JsonResponse
    {
        return response()->json(['agents' => Agent::query()->with('responsibleUser:id,name,email')->with('roles:id,name,slug')->withCount('apiTokens')->orderByDesc('id')->paginate(25)]);
    }

    public function accessCatalog(): JsonResponse
    {
        return response()->json([
            'roles' => Role::query()->with('permissions:id,slug,domain,action,is_owner_only')->orderBy('subject_type')->orderBy('name')->get(),
            'permissions' => Permission::query()->orderBy('domain')->orderBy('action')->get(['id', 'slug', 'domain', 'action', 'description', 'is_owner_only', 'is_future']),
        ]);
    }

    public function tokens(Request $request): JsonResponse
    {
        $actor = $request->user();
        $query = ApiToken::query()->with('createdBy:id,name')->orderByDesc('id');
        if (! app(AuthorizationService::class)->isOwner($actor)) {
            $query->where(function (Builder $query) use ($actor): void {
                $query->where('created_by_user_id', $actor->getKey())
                    ->orWhere(fn (Builder $target) => $target->where('tokenable_type', $actor->getMorphClass())->where('tokenable_id', $actor->getKey()));
            });
        }

        return response()->json(['tokens' => $query->paginate(25)->through(fn (ApiToken $token): array => $this->tokenPayload($token))]);
    }

    public function events(): JsonResponse
    {
        return response()->json([
            'security_events' => SecurityEvent::query()->latest('created_at')->limit(100)->get(['id', 'actor_type', 'actor_id', 'event', 'subject_type', 'subject_id', 'ip_address', 'success', 'created_at']),
            'audit_logs' => AuditLog::query()->latest('created_at')->limit(100)->get(['id', 'actor_type', 'actor_id', 'action', 'target_type', 'target_id', 'metadata', 'created_at']),
        ]);
    }

    public function createUser(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'string', 'min:12'], 'access_expires_at' => ['nullable', 'date', 'after:now']]);
        $user = $this->users->create($request->user(), $data);

        return response()->json(['user' => $user->only(['id', 'name', 'email', 'status', 'access_expires_at'])], 201);
    }

    public function createAgent(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['nullable', 'string', 'max:100', 'alpha_dash', 'unique:agents,identifier'],
            'name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:2000'],
            'provider' => ['nullable', 'string', 'max:255'], 'responsible_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'access_expires_at' => ['nullable', 'date', 'after:now'], 'rate_limit_per_minute' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'operation_limit' => ['nullable', 'integer', 'min:1'], 'operation_window_seconds' => ['nullable', 'integer', 'min:1'], 'allowed_ips' => ['nullable', 'array', 'max:50'], 'allowed_ips.*' => ['ip'],
        ]);
        $agent = $this->agents->create($request->user(), $data);

        return response()->json(['agent' => $agent], 201);
    }

    public function userAction(Request $request, User $user, string $action): JsonResponse
    {
        try {
            match ($action) {
                'suspend' => $this->users->suspend($request->user(), $user),
                'activate' => $this->users->activate($request->user(), $user),
                'disable' => $this->users->disable($request->user(), $user),
                default => abort(404),
            };
        } catch (\RuntimeException|AuthorizationException) {
            return response()->json(['message' => 'این عملیات برای حساب انتخاب‌شده مجاز نیست.'], 403);
        }

        return response()->json(['updated' => true]);
    }

    public function agentAction(Request $request, Agent $agent, string $action): JsonResponse
    {
        try {
            match ($action) {
                'suspend' => $this->agents->suspend($request->user(), $agent),
                'activate' => $this->agents->activate($request->user(), $agent),
                default => abort(404),
            };
        } catch (\RuntimeException|AuthorizationException) {
            return response()->json(['message' => 'این عملیات برای عامل انتخاب‌شده مجاز نیست.'], 403);
        }

        return response()->json(['updated' => true]);
    }

    public function createRole(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'slug' => ['required', 'alpha_dash', 'max:100', 'unique:roles,slug'],
            'subject_type' => ['required', Rule::in(['human', 'agent'])], 'description' => ['nullable', 'string', 'max:1000'],
        ]);
        try {
            $role = $this->access->createCustomRole($request->user(), $data);
        } catch (\RuntimeException|InvalidArgumentException|AuthorizationException) {
            return response()->json(['message' => 'ساخت این نقش مجاز نیست.'], 403);
        }

        return response()->json(['role' => $role], 201);
    }

    public function assignRole(Request $request): JsonResponse
    {
        $data = $request->validate(['role_id' => ['required', 'integer', 'exists:roles,id'], 'user_id' => ['nullable', 'integer', 'exists:users,id'], 'agent_id' => ['nullable', 'integer', 'exists:agents,id'], 'effect' => ['sometimes', Rule::in(['allow', 'deny'])]]);
        if ((isset($data['user_id']) ? 1 : 0) + (isset($data['agent_id']) ? 1 : 0) !== 1) {
            return response()->json(['message' => 'یک حساب را انتخاب کنید.'], 422);
        }
        $target = isset($data['user_id']) ? User::query()->findOrFail($data['user_id']) : Agent::query()->findOrFail($data['agent_id']);
        try {
            $this->access->assignRole($request->user(), $target, Role::query()->findOrFail($data['role_id']), $data['effect'] ?? 'allow');
        } catch (\RuntimeException|AuthorizationException) {
            return response()->json(['message' => 'واگذاری این نقش مجاز نیست.'], 403);
        }

        return response()->json(['assigned' => true]);
    }

    public function setPermission(Request $request): JsonResponse
    {
        $data = $request->validate([
            'permission_id' => ['required', 'integer', 'exists:permissions,id'], 'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'], 'effect' => ['required', Rule::in(['allow', 'deny'])],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);
        if ((isset($data['user_id']) ? 1 : 0) + (isset($data['agent_id']) ? 1 : 0) !== 1) {
            return response()->json(['message' => 'یک حساب را انتخاب کنید.'], 422);
        }
        $target = isset($data['user_id']) ? User::query()->findOrFail($data['user_id']) : Agent::query()->findOrFail($data['agent_id']);
        try {
            $this->access->setDirectPermission($request->user(), $target, Permission::query()->findOrFail($data['permission_id']), $data['effect'], $data['starts_at'] ?? null, $data['ends_at'] ?? null);
        } catch (\RuntimeException|AuthorizationException) {
            return response()->json(['message' => 'اعمال این مجوز مجاز نیست.'], 403);
        }

        return response()->json(['updated' => true]);
    }

    public function setRolePermission(Request $request, Role $role): JsonResponse
    {
        $data = $request->validate(['permission_id' => ['required', 'integer', 'exists:permissions,id'], 'effect' => ['required', Rule::in(['allow', 'deny'])], 'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at']]);
        try {
            $this->access->setRolePermission($request->user(), $role, Permission::query()->findOrFail($data['permission_id']), $data['effect'], $data['starts_at'] ?? null, $data['ends_at'] ?? null);
        } catch (\RuntimeException|AuthorizationException) {
            return response()->json(['message' => 'تغییر مجوز این نقش مجاز نیست.'], 403);
        }

        return response()->json(['updated' => true]);
    }

    public function createToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'abilities' => ['required', 'array', 'min:1'], 'abilities.*' => ['string', 'max:100'],
            'expires_at' => ['nullable', 'date', 'after:now'], 'resource_scopes' => ['nullable', 'array', 'max:50'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'], 'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'allowed_ips' => ['nullable', 'array', 'max:50'], 'allowed_ips.*' => ['ip'], 'rate_limit_per_minute' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'operation_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'operation_window_seconds' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        if (isset($data['user_id'], $data['agent_id'])) {
            return response()->json(['message' => 'فقط یک صاحب توکن انتخاب کنید.'], 422);
        }
        $actor = $request->user();
        $target = isset($data['user_id']) ? User::query()->findOrFail($data['user_id']) : (isset($data['agent_id']) ? Agent::query()->findOrFail($data['agent_id']) : $actor);
        try {
            $issued = $this->tokens->issue($target, $data['name'], $data['abilities'], isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : null, $data['resource_scopes'] ?? null, $actor, array_intersect_key($data, array_flip(['allowed_ips', 'rate_limit_per_minute', 'operation_limit', 'operation_window_seconds'])));
        } catch (AuthorizationException) {
            return response()->json(['message' => 'صدور این توکن مجاز نیست.'], 403);
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'محدوده دسترسی توکن معتبر نیست.'], 422);
        }

        return response()->json(['token' => $issued['plain_text_token'], 'token_id' => $issued['model']->getKey(), 'name' => $issued['model']->name, 'expires_at' => $issued['model']->expires_at], 201);
    }

    public function tokenAction(Request $request, ApiToken $token, string $action): JsonResponse
    {
        try {
            if ($action === 'revoke') {
                $this->tokens->revoke($token, $request->user());

                return response()->json(['revoked' => true]);
            }
            if ($action === 'rotate') {
                $rotated = $this->tokens->rotate($token, $request->user());

                return response()->json(['token' => $rotated['plain_text_token'], 'token_id' => $rotated['model']->getKey()], 201);
            }
            abort(404);
        } catch (AuthorizationException) {
            return response()->json(['message' => 'مدیریت این توکن مجاز نیست.'], 403);
        } catch (InvalidArgumentException) {
            return response()->json(['message' => 'توکن منقضی یا غیرقابل چرخش است.'], 422);
        }
    }

    public function sessions(Request $request, User $user): JsonResponse
    {
        if (SiteOwner::query()->where('user_id', $user->getKey())->exists() && ! app(AuthorizationService::class)->isOwner($request->user())) {
            abort(403);
        }

        return response()->json(['sessions' => DB::table('sessions')->where('user_id', $user->getKey())->get(['id', 'ip_address', 'user_agent', 'last_activity'])]);
    }

    public function revokeSession(Request $request, User $user, string $sessionId): JsonResponse
    {
        if (SiteOwner::query()->where('user_id', $user->getKey())->exists() || $request->user()->is($user)) {
            abort(403);
        }
        DB::table('sessions')->where('id', $sessionId)->where('user_id', $user->getKey())->delete();

        return response()->json(['revoked' => true]);
    }

    private function tokenPayload(ApiToken $token): array
    {
        return ['id' => $token->id, 'name' => $token->name, 'tokenable_type' => $token->tokenable_type, 'tokenable_id' => $token->tokenable_id, 'abilities' => $token->abilities, 'resource_scopes' => $token->resource_scopes, 'allowed_ips' => $token->allowed_ips, 'expires_at' => $token->expires_at, 'last_used_at' => $token->last_used_at, 'revoked_at' => $token->revoked_at, 'created_at' => $token->created_at, 'created_by' => $token->createdBy?->name];
    }
}
