<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class IdentitySeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [];
        foreach (PermissionCatalog::definitions() as $definition) {
            $permission = Permission::updateOrCreate(['slug' => $definition['slug']], $definition);
            $permissions[$permission->slug] = $permission;
        }

        foreach (PermissionCatalog::roles() as $definition) {
            $role = Role::updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['name'],
                    'subject_type' => $definition['subject_type'],
                    'is_system' => $definition['is_system'],
                    'is_owner_role' => $definition['is_owner_role'],
                ],
            );
            foreach ($permissions as $permission) {
                if (! collect($definition['patterns'])->contains(fn (string $pattern): bool => PermissionCatalog::matches($pattern, $permission->slug))) {
                    continue;
                }
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $role->getKey(), 'permission_id' => $permission->getKey()],
                    ['effect' => 'allow', 'starts_at' => null, 'ends_at' => null],
                );
            }
        }
    }
}
