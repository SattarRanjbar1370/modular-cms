<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class IdentityManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_owner_can_list_users_and_tokens_without_exposing_password_or_hash_fields(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        User::factory()->create(['name' => 'Member']);

        $this->actingAs($owner)->getJson('/admin/identity/users')
            ->assertOk()
            ->assertJsonPath('users.data.0.name', 'Member')
            ->assertJsonMissingPath('users.data.0.password')
            ->assertJsonMissingPath('users.data.0.remember_token');

        $this->actingAs($owner)->getJson('/admin/identity/tokens')
            ->assertOk()
            ->assertJsonMissingPath('tokens.data.0.token_hash')
            ->assertJsonMissingPath('tokens.data.0.token');
    }

    public function test_user_creation_uses_existing_service_and_owner_cannot_be_suspended(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        $this->actingAs($owner)->postJson('/admin/identity/users', [
            'name' => 'New Member',
            'email' => 'new-member@example.test',
            'password' => 'a-strong-local-password',
            'access_expires_at' => now()->addMonth()->toISOString(),
        ])->assertCreated()->assertJsonPath('user.name', 'New Member');

        $this->actingAs($owner)->postJson('/admin/identity/users/'.$owner->id.'/suspend', [])
            ->assertForbidden();
        $this->assertSame('active', $owner->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.created']);
    }

    public function test_human_without_user_management_permission_cannot_list_or_create_accounts(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $viewer = User::factory()->create();
        app(AccessManagementService::class)->assignRole($owner, $viewer, Role::query()->where('slug', 'viewer')->firstOrFail());

        $this->actingAs($viewer)->getJson('/admin/identity/users')->assertForbidden();
        $this->actingAs($viewer)->postJson('/admin/identity/users', [
            'name' => 'Unauthorized', 'email' => 'unauthorized@example.test', 'password' => 'a-strong-local-password',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'unauthorized@example.test']);
    }

    public function test_token_creation_shows_secret_once_and_list_returns_metadata_only(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        $response = $this->actingAs($owner)->postJson('/admin/identity/tokens', [
            'name' => 'Dashboard token',
            'abilities' => ['users.view'],
            'expires_at' => now()->addDays(10)->toISOString(),
        ])->assertCreated()->assertJsonPath('name', 'Dashboard token');

        $plainToken = $response->json('token');
        $this->assertIsString($plainToken);
        $this->assertStringStartsWith('mc_', $plainToken);

        $listed = $this->actingAs($owner)->getJson('/admin/identity/tokens')->assertOk();
        $this->assertStringNotContainsString($plainToken, $listed->getContent());
        $this->assertStringNotContainsString('token_hash', $listed->getContent());
        $this->assertDatabaseHas('api_tokens', ['name' => 'Dashboard token', 'tokenable_id' => $owner->id]);
    }

    public function test_authenticated_identity_response_reports_totp_state_without_secret(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        $this->actingAs($owner)->getJson('/auth/me')->assertOk()
            ->assertJsonPath('user.two_factor_enabled', false)
            ->assertJsonMissingPath('user.secret')
            ->assertJsonMissingPath('user.recovery_codes');
    }

    public function test_permission_assignment_cannot_exceed_the_actors_permission_ceiling(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $actor = User::factory()->create();
        $target = User::factory()->create();
        $role = app(AccessManagementService::class)->createCustomRole($owner, ['name' => 'Delegator', 'slug' => 'delegator', 'subject_type' => 'human']);
        $managePermissions = Permission::query()->where('slug', 'permissions.assign')->firstOrFail();
        $excessPermission = Permission::query()->where('slug', 'users.create')->firstOrFail();
        DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $managePermissions->id, 'effect' => 'allow']);
        app(AccessManagementService::class)->assignRole($owner, $actor, $role);

        $this->expectException(RuntimeException::class);
        app(AccessManagementService::class)->setDirectPermission($actor, $target, $excessPermission, 'allow');
    }
}
