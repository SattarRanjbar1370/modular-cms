<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class AccessManagementService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SecurityEventService $events,
    ) {}

    public function assignRole(User|Agent $actor, User|Agent $target, Role $role, string $effect = 'allow'): void
    {
        $this->assertEffect($effect);
        $this->assertCanManage($actor, 'roles.assign');
        $this->assertTargetCanBeManaged($actor, $target);

        if ($role->is_owner_role || $role->subject_type !== ($target instanceof User ? 'human' : 'agent')) {
            throw new RuntimeException('This role cannot be assigned to the selected account.');
        }
        if ($effect === 'allow' && ! $this->authorization->isOwner($actor)) {
            foreach ($role->permissions()->wherePivot('effect', 'allow')->get() as $permission) {
                if ($permission->is_owner_only || ! $this->authorization->allows($actor, $permission->slug)) {
                    throw new RuntimeException('The actor cannot grant the complete permission set of this role.');
                }
            }
        }

        DB::transaction(function () use ($actor, $target, $role, $effect): void {
            $table = $target instanceof User ? 'role_user' : 'role_agent';
            $column = $target instanceof User ? 'user_id' : 'agent_id';
            DB::table($table)->updateOrInsert(
                [$column => $target->getKey(), 'role_id' => $role->getKey()],
                ['effect' => $effect, 'starts_at' => null, 'ends_at' => null],
            );
            $this->events->audit('access.role_assigned', $actor, $target, ['role_id' => $role->getKey(), 'effect' => $effect]);
        });
    }

    public function setDirectPermission(User|Agent $actor, User|Agent $target, Permission $permission, string $effect = 'allow', ?string $startsAt = null, ?string $endsAt = null): void
    {
        $this->assertEffect($effect);
        $this->assertCanManage($actor, 'permissions.assign');
        $this->assertTargetCanBeManaged($actor, $target);

        if ($permission->is_owner_only || ($effect === 'allow' && ! $this->authorization->allows($actor, $permission->slug))) {
            throw new RuntimeException('The actor cannot grant this permission.');
        }

        DB::transaction(function () use ($actor, $target, $permission, $effect, $startsAt, $endsAt): void {
            $table = $target instanceof User ? 'user_permissions' : 'agent_permissions';
            $column = $target instanceof User ? 'user_id' : 'agent_id';
            DB::table($table)->updateOrInsert(
                [$column => $target->getKey(), 'permission_id' => $permission->getKey()],
                ['effect' => $effect, 'scope_json' => null, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'updated_at' => now(), 'created_at' => now()],
            );
            $this->events->audit('access.direct_permission_changed', $actor, $target, ['permission' => $permission->slug, 'effect' => $effect]);
        });
    }

    public function createCustomRole(User|Agent $actor, array $attributes): Role
    {
        $this->assertCanManage($actor, 'roles.create');
        $subjectType = $attributes['subject_type'] ?? ($actor instanceof User ? 'human' : 'agent');
        if (! in_array($subjectType, ['human', 'agent'], true)) {
            throw new InvalidArgumentException('Invalid role subject type.');
        }
        if (! $this->authorization->isOwner($actor) && $subjectType !== ($actor instanceof User ? 'human' : 'agent')) {
            throw new RuntimeException('The actor cannot create a role for another subject type.');
        }

        $role = Role::create([
            'name' => $attributes['name'],
            'slug' => $attributes['slug'],
            'subject_type' => $subjectType,
            'description' => $attributes['description'] ?? null,
            'is_system' => false,
            'is_owner_role' => false,
        ]);
        $this->events->audit('access.role_created', $actor, $role);

        return $role;
    }

    public function deleteCustomRole(User|Agent $actor, Role $role): void
    {
        $this->assertCanManage($actor, 'roles.delete');
        if ($role->is_system || $role->is_owner_role) {
            throw new RuntimeException('System and owner roles cannot be deleted.');
        }
        if ($role->users()->whereHas('ownerRecord')->exists()) {
            throw new RuntimeException('A role assigned to the owner cannot be deleted.');
        }
        if (! $this->authorization->isOwner($actor)) {
            foreach ($role->permissions()->wherePivot('effect', 'allow')->get() as $permission) {
                if ($permission->is_owner_only || ! $this->authorization->allows($actor, $permission->slug)) {
                    throw new RuntimeException('The actor cannot delete a role beyond its permission ceiling.');
                }
            }
        }
        DB::transaction(function () use ($actor, $role): void {
            $role->delete();
            $this->events->audit('access.role_deleted', $actor, $role);
        });
    }

    public function setRolePermission(User|Agent $actor, Role $role, Permission $permission, string $effect = 'allow', ?string $startsAt = null, ?string $endsAt = null): void
    {
        $this->assertEffect($effect);
        $this->assertCanManage($actor, 'permissions.assign');
        if ($role->is_system || $role->is_owner_role) {
            throw new RuntimeException('System and owner roles cannot be changed.');
        }
        if ($permission->is_owner_only || ($effect === 'allow' && ! $this->authorization->allows($actor, $permission->slug))) {
            throw new RuntimeException('The actor cannot grant this role permission.');
        }
        if (! $this->authorization->isOwner($actor)) {
            $assignedUsers = $role->users()->get();
            $assignedAgents = $role->agents()->get();
            foreach ($assignedUsers->concat($assignedAgents) as $assignee) {
                $current = $this->authorization->effectivePermissions($assignee);
                if ($effect === 'allow' && ! in_array($permission->slug, $current, true) && ! $this->authorization->allows($actor, $permission->slug)) {
                    throw new RuntimeException('The role change exceeds the actor permission ceiling.');
                }
            }
        }

        DB::transaction(function () use ($actor, $role, $permission, $effect, $startsAt, $endsAt): void {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $role->getKey(), 'permission_id' => $permission->getKey()],
                ['effect' => $effect, 'starts_at' => $startsAt, 'ends_at' => $endsAt],
            );
            $this->events->audit('access.role_permission_changed', $actor, $role, ['permission' => $permission->slug, 'effect' => $effect, 'starts_at' => $startsAt, 'ends_at' => $endsAt]);
        });
    }

    private function assertCanManage(User|Agent $actor, string $permission): void
    {
        if (! $this->authorization->allows($actor, $permission)) {
            throw new RuntimeException('The actor is not authorized for this access-management operation.');
        }
    }

    private function assertTargetCanBeManaged(User|Agent $actor, User|Agent $target): void
    {
        if ($this->authorization->isOwner($target)) {
            throw new RuntimeException('Owner access must be changed through the ownership workflow.');
        }
        if ($actor->is($target)) {
            throw new RuntimeException('An account cannot change its own access through delegation.');
        }
        if ($this->authorization->isOwner($actor)) {
            return;
        }

        foreach ($this->authorization->effectivePermissions($target) as $permission) {
            if (! $this->authorization->allows($actor, $permission)) {
                throw new RuntimeException('The actor cannot manage an account with a higher permission ceiling.');
            }
        }
    }

    private function assertEffect(string $effect): void
    {
        if (! in_array($effect, ['allow', 'deny'], true)) {
            throw new InvalidArgumentException('Effect must be allow or deny.');
        }
    }
}
