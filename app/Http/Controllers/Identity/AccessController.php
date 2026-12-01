<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccessController extends Controller
{
    public function __construct(private readonly AccessManagementService $access) {}

    public function assignRole(Request $request): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        $data = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'effect' => ['sometimes', 'in:allow,deny'],
        ]);
        $target = isset($data['agent_id']) ? Agent::query()->findOrFail($data['agent_id']) : User::query()->findOrFail($data['user_id']);
        try {
            $this->access->assignRole($actor, $target, Role::query()->findOrFail($data['role_id']), $data['effect'] ?? 'allow');
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The access change is not permitted.'], 403);
        }

        return response()->json(['assigned' => true]);
    }

    public function setPermission(Request $request): JsonResponse
    {
        $actor = $request->user('api');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);
        $data = $request->validate([
            'permission_id' => ['required', 'integer', 'exists:permissions,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'agent_id' => ['nullable', 'integer', 'exists:agents,id'],
            'effect' => ['sometimes', 'in:allow,deny'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ]);
        if ((isset($data['user_id']) && isset($data['agent_id'])) || (! isset($data['user_id']) && ! isset($data['agent_id']))) {
            return response()->json(['message' => 'Choose exactly one access target.'], 422);
        }
        $target = isset($data['agent_id']) ? Agent::query()->findOrFail($data['agent_id']) : User::query()->findOrFail($data['user_id']);
        try {
            $this->access->setDirectPermission($actor, $target, Permission::query()->findOrFail($data['permission_id']), $data['effect'] ?? 'allow', $data['starts_at'] ?? null, $data['ends_at'] ?? null);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The access change is not permitted.'], 403);
        }

        return response()->json(['updated' => true]);
    }
}
