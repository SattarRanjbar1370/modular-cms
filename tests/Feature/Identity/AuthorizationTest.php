<?php

namespace Tests\Feature\Identity;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\AuthorizationService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_multiple_roles_allow_but_direct_deny_wins(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $subject = User::factory()->create();
        $access = app(AccessManagementService::class);
        $access->assignRole($owner, $subject, Role::where('slug', 'editor')->firstOrFail());
        $access->assignRole($owner, $subject, Role::where('slug', 'viewer')->firstOrFail());
        $permission = Permission::where('slug', 'posts.create')->firstOrFail();
        $access->setDirectPermission($owner, $subject, $permission, 'deny');

        $authorization = app(AuthorizationService::class);
        $this->assertFalse($authorization->allows($subject, 'posts.create'));
        $this->assertTrue($authorization->allows($subject, 'posts.view'));
    }

    public function test_non_owner_cannot_grant_beyond_its_own_ceiling(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $manager = User::factory()->create();
        $subject = User::factory()->create();
        $access = app(AccessManagementService::class);
        $access->assignRole($owner, $manager, Role::where('slug', 'manager')->firstOrFail());
        $permission = Permission::where('slug', 'posts.publish')->firstOrFail();

        $this->expectException(RuntimeException::class);
        $access->setDirectPermission($manager, $subject, $permission, 'allow');
    }

    public function test_permission_changes_apply_without_reissuing_token(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $subject = User::factory()->create();
        $permission = Permission::where('slug', 'posts.view')->firstOrFail();
        app(AccessManagementService::class)->setDirectPermission($owner, $subject, $permission, 'allow');
        $authorization = app(AuthorizationService::class);
        $this->assertTrue($authorization->allows($subject, 'posts.view'));
        app(AccessManagementService::class)->setDirectPermission($owner, $subject, $permission, 'deny');
        $this->assertFalse($authorization->allows($subject, 'posts.view'));
    }

    public function test_non_owner_cannot_change_owner_or_self_access(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $manager = User::factory()->create();
        $access = app(AccessManagementService::class);
        $access->assignRole($owner, $manager, Role::where('slug', 'manager')->firstOrFail());
        $access->setDirectPermission($owner, $manager, Permission::where('slug', 'roles.assign')->firstOrFail());

        try {
            $access->assignRole($manager, $owner, Role::where('slug', 'viewer')->firstOrFail());
            $this->fail('A non-owner changed the owner access.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        try {
            $access->setDirectPermission($manager, $manager, Permission::where('slug', 'posts.view')->firstOrFail());
            $this->fail('A non-owner changed its own access.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }
    }

    public function test_non_owner_cannot_modify_an_account_with_a_higher_permission_ceiling(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $manager = User::factory()->create();
        $administrator = User::factory()->create();
        $access = app(AccessManagementService::class);
        $access->assignRole($owner, $manager, Role::where('slug', 'manager')->firstOrFail());
        $access->setDirectPermission($owner, $manager, Permission::where('slug', 'roles.assign')->firstOrFail());
        $access->assignRole($owner, $administrator, Role::where('slug', 'administrator')->firstOrFail());

        $this->expectException(RuntimeException::class);
        $access->assignRole($manager, $administrator, Role::where('slug', 'viewer')->firstOrFail());
    }

    public function test_non_owner_cannot_create_a_custom_role_for_another_subject_type(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $manager = User::factory()->create();
        $access = app(AccessManagementService::class);
        $access->assignRole($owner, $manager, Role::where('slug', 'manager')->firstOrFail());
        $access->setDirectPermission($owner, $manager, Permission::where('slug', 'roles.create')->firstOrFail());

        $this->expectException(RuntimeException::class);
        $access->createCustomRole($manager, ['name' => 'Agent Role', 'slug' => 'agent-role', 'subject_type' => 'agent']);
    }
}
