<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\ApiToken;
use App\Models\Permission;
use App\Models\SiteOwner;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AuthorizationService
{
    public function allows(User|Agent $actor, string $permission, ?ApiToken $token = null, ?string $resourceType = null, ?string $resourceId = null): bool
    {
        $token ??= app()->bound('request') ? request()->attributes->get('api_token') : null;

        return $this->evaluate($actor, $permission, $token, $resourceType, $resourceId);
    }

    public function allowsForAccount(User|Agent $actor, string $permission, ?string $resourceType = null, ?string $resourceId = null): bool
    {
        return $this->evaluate($actor, $permission, null, $resourceType, $resourceId);
    }

    public function canIssueTokenFor(User|Agent $actor, User|Agent $target): bool
    {
        if (! $actor->isAccessActive() || ! $target->isAccessActive()) {
            return false;
        }

        if ($actor->is($target)) {
            return $this->allows($actor, 'tokens.create');
        }

        $resourceType = $this->resourceType($target);
        $resourceId = (string) $target->getKey();
        if (! $this->allows($actor, 'tokens.create', null, $resourceType, $resourceId)) {
            return false;
        }

        $managementPermission = $target instanceof User ? 'users.update' : 'agents.update';

        return $this->allows($actor, $managementPermission, null, $resourceType, $resourceId);
    }

    public function canManageToken(User|Agent $actor, ApiToken $token, string $operationPermission): bool
    {
        $target = $token->tokenable;
        if (! $target instanceof User && ! $target instanceof Agent) {
            return false;
        }

        $resourceType = $this->resourceType($target);
        $resourceId = (string) $target->getKey();
        if (! $this->allows($actor, $operationPermission, null, $resourceType, $resourceId)) {
            return false;
        }

        if ($actor->is($target)) {
            return true;
        }

        $managementPermission = $target instanceof User ? 'users.update' : 'agents.update';

        return $this->allows($actor, $managementPermission, null, $resourceType, $resourceId);
    }

    public function resourceType(User|Agent $subject): string
    {
        return $subject instanceof User ? 'user' : 'agent';
    }

    /**
     * Return the resource IDs visible to the current token for a permission.
     * Null means unrestricted; an empty list means denied.
     *
     * @return list<string>|null
     */
    public function resourceScopeIds(User|Agent $actor, string $permission, string $resourceType): ?array
    {
        if (! $this->allowsForAccount($actor, $permission)) {
            return [];
        }

        $token = app()->bound('request') ? request()->attributes->get('api_token') : null;
        if (! $token instanceof ApiToken) {
            return null;
        }
        if (! $this->tokenMayBeUsed($token, $actor) || ! $this->tokenAllows($token, $permission)) {
            return [];
        }
        if (! $token->resource_scopes) {
            return null;
        }

        $ids = [];
        foreach ($token->resource_scopes as $scope) {
            if (($scope['resource_type'] ?? null) !== $resourceType
                || ! $this->windowIsActive($scope['starts_at'] ?? null, $scope['ends_at'] ?? null)) {
                continue;
            }
            $permissionMatches = in_array('*', $scope['permissions'] ?? [], true)
                || in_array($permission, $scope['permissions'] ?? [], true);
            if (! $permissionMatches) {
                continue;
            }
            if (($scope['resource_id'] ?? null) === null) {
                return null;
            }
            $ids[] = (string) $scope['resource_id'];
        }

        return array_values(array_unique($ids));
    }

    private function evaluate(User|Agent $actor, string $permission, ?ApiToken $token, ?string $resourceType, ?string $resourceId): bool
    {
        if (! $actor->isAccessActive()) {
            return false;
        }

        if ($token instanceof ApiToken && ! $this->tokenMayBeUsed($token, $actor)) {
            return false;
        }

        $permissionModel = Permission::query()->where('slug', $permission)->first();
        if (! $permissionModel) {
            return false;
        }

        if ($this->isOwner($actor)) {
            return $this->tokenAllows($token, $permission)
                && $this->resourceScopeAllows($token, $permission, $resourceType, $resourceId);
        }

        if ($permissionModel->is_owner_only) {
            return false;
        }

        $grants = $this->grants($actor);
        $allowed = false;
        foreach ($grants as $grant) {
            if (! $this->windowIsActive($grant->starts_at, $grant->ends_at)) {
                continue;
            }
            if ($grant->slug !== $permission) {
                continue;
            }
            if ($grant->effect === 'deny') {
                return false;
            }
            $allowed = true;
        }

        return $allowed
            && $this->tokenAllows($token, $permission)
            && $this->resourceScopeAllows($token, $permission, $resourceType, $resourceId);
    }

    /**
     * @return list<string>
     */
    public function effectivePermissions(User|Agent $actor, ?ApiToken $token = null): array
    {
        return Permission::query()->pluck('slug')->filter(
            fn (string $permission): bool => $token instanceof ApiToken
                ? $this->allows($actor, $permission, $token)
                : $this->allowsForAccount($actor, $permission),
        )->values()->all();
    }

    public function isOwner(User|Agent $actor): bool
    {
        return $actor instanceof User && SiteOwner::query()->where('id', 1)->where('user_id', $actor->getKey())->exists();
    }

    /**
     * @return list<object>
     */
    private function grants(User|Agent $actor): array
    {
        $subjectType = $actor instanceof User ? 'human' : 'agent';
        $pivotTable = $actor instanceof User ? 'role_user' : 'role_agent';
        $subjectColumn = $actor instanceof User ? 'user_id' : 'agent_id';
        $directTable = $actor instanceof User ? 'user_permissions' : 'agent_permissions';

        $roleGrants = DB::table($pivotTable)
            ->join('roles', 'roles.id', '=', $pivotTable.'.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where($pivotTable.'.'.$subjectColumn, $actor->getAuthIdentifier())
            ->where('roles.subject_type', $subjectType)
            ->select([
                'permissions.slug',
                'role_permissions.effect as permission_effect',
                $pivotTable.'.effect as role_effect',
                'role_permissions.starts_at',
                'role_permissions.ends_at',
            ])
            ->get()
            ->map(function (object $grant): object {
                $grant->effect = $grant->role_effect === 'deny' ? 'deny' : $grant->permission_effect;

                return $grant;
            });

        $directGrants = DB::table($directTable)
            ->join('permissions', 'permissions.id', '=', $directTable.'.permission_id')
            ->where($directTable.'.'.$subjectColumn, $actor->getAuthIdentifier())
            ->select(['permissions.slug', $directTable.'.effect', $directTable.'.starts_at', $directTable.'.ends_at'])
            ->get();

        return $roleGrants->concat($directGrants)->all();
    }

    private function tokenMayBeUsed(ApiToken $token, User|Agent $actor): bool
    {
        if (! $token->isUsable()) {
            return false;
        }

        if ($token->tokenable_type !== $actor->getMorphClass()
            || (int) $token->tokenable_id !== (int) $actor->getAuthIdentifier()) {
            return false;
        }

        if (! $token->allowed_ips) {
            return true;
        }

        return app()->bound('request') && in_array(request()->ip(), $token->allowed_ips, true);
    }

    private function tokenAllows(?ApiToken $token, string $permission): bool
    {
        if (! $token) {
            return true;
        }

        foreach ($token->abilities ?? [] as $ability) {
            if ($ability === '*' || $ability === $permission || (str_ends_with($ability, '.*') && str_starts_with($permission, substr($ability, 0, -1)))) {
                return true;
            }
        }

        return false;
    }

    private function resourceScopeAllows(?ApiToken $token, string $permission, ?string $resourceType, ?string $resourceId): bool
    {
        if (! $token || ! $token->resource_scopes) {
            return true;
        }

        if (! $resourceType) {
            return false;
        }

        foreach ($token->resource_scopes as $scope) {
            $resourceMatches = ($scope['resource_type'] ?? null) === $resourceType
                && (($scope['resource_id'] ?? null) === null || (string) ($scope['resource_id'] ?? '') === (string) $resourceId);
            $permissionMatches = in_array('*', $scope['permissions'] ?? [], true)
                || in_array($permission, $scope['permissions'] ?? [], true);
            if ($resourceMatches && $permissionMatches && $this->windowIsActive($scope['starts_at'] ?? null, $scope['ends_at'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function windowIsActive(?string $startsAt, ?string $endsAt): bool
    {
        try {
            $now = now();

            return (! $startsAt || Carbon::parse($startsAt)->lessThanOrEqualTo($now))
                && (! $endsAt || Carbon::parse($endsAt)->greaterThanOrEqualTo($now));
        } catch (\Throwable) {
            return false;
        }
    }
}
