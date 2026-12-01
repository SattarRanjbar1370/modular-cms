<?php

namespace Tests\Feature\Identity;

use App\Models\Agent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\ApiTokenService;
use App\Services\AuthorizationService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_valid_invalid_expired_and_revoked_tokens_are_distinguished(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $issued = app(ApiTokenService::class)->issue($owner, 'test', ['system.view']);

        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/identity/me')->assertOk();
        $this->requestWithToken('mc_invalid')->getJson('/api/v1/identity/me')->assertUnauthorized();

        $issued['model']->update(['expires_at' => now()->subMinute()]);
        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/identity/me')->assertUnauthorized();

        $fresh = app(ApiTokenService::class)->issue($owner, 'revocable', ['system.view']);
        app(ApiTokenService::class)->revoke($fresh['model'], $owner);
        $this->requestWithToken($fresh['plain_text_token'])->getJson('/api/v1/identity/me')->assertUnauthorized();
    }

    public function test_agent_token_is_independent_and_raw_value_is_not_stored(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $agent = Agent::factory()->create(['responsible_user_id' => $owner->id]);
        $role = Role::query()->where('slug', 'agent-observer')->firstOrFail();
        $agent->roles()->attach($role, ['effect' => 'allow']);
        $issued = app(ApiTokenService::class)->issue($agent, 'agent-api', ['posts.view'], null, null, $owner);

        $this->assertNotSame($issued['plain_text_token'], $issued['model']->token_hash);
        $this->assertSame(hash('sha256', $issued['plain_text_token']), $issued['model']->token_hash);
        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/identity/me')
            ->assertOk()
            ->assertJsonPath('type', 'agent');

        $agent->update(['status' => 'suspended', 'suspended_at' => now()]);
        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/identity/me')->assertUnauthorized();
    }

    public function test_resource_scope_cannot_be_bypassed(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $token = app(ApiTokenService::class)->issue($owner, 'scoped', ['posts.view'], null, [[
            'resource_type' => 'post',
            'resource_id' => '42',
            'permissions' => ['posts.view'],
        ]])['model'];
        $authorization = app(AuthorizationService::class);

        $this->assertTrue($authorization->allows($owner, 'posts.view', $token, 'post', '42'));
        $this->assertFalse($authorization->allows($owner, 'posts.view', $token, 'post', '43'));
        $this->assertFalse($authorization->allows($owner, 'posts.view', $token));
    }

    public function test_view_permission_is_not_enough_to_issue_for_another_account(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $actor = User::factory()->create();
        $target = User::factory()->create();
        $access = app(AccessManagementService::class);
        $access->setDirectPermission($owner, $actor, Permission::where('slug', 'tokens.create')->firstOrFail());
        $access->setDirectPermission($owner, $actor, Permission::where('slug', 'users.view')->firstOrFail());

        $this->expectException(AuthorizationException::class);
        app(ApiTokenService::class)->issue($target, 'other-account', ['system.view'], null, null, $actor);
    }

    public function test_agent_cannot_issue_a_higher_privilege_token_for_another_agent(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $issuer = Agent::factory()->create();
        $issuer->roles()->attach(Role::where('slug', 'agent-administrator')->firstOrFail(), ['effect' => 'allow']);
        $target = Agent::factory()->create();
        $target->roles()->attach(Role::where('slug', 'agent-site-manager')->firstOrFail(), ['effect' => 'allow']);

        $this->expectException(AuthorizationException::class);
        app(ApiTokenService::class)->issue($target, 'cross-agent', ['posts.publish'], null, null, $issuer);
    }

    public function test_revoke_and_rotate_require_management_of_the_other_account(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $actor = User::factory()->create();
        $target = User::factory()->create();
        $access = app(AccessManagementService::class);
        $access->setDirectPermission($owner, $target, Permission::where('slug', 'posts.view')->firstOrFail());
        $access->setDirectPermission($owner, $actor, Permission::where('slug', 'tokens.revoke')->firstOrFail());
        $access->setDirectPermission($owner, $actor, Permission::where('slug', 'tokens.rotate')->firstOrFail());
        $token = app(ApiTokenService::class)->issue($target, 'target-token', ['posts.view'], null, null, $owner);

        try {
            app(ApiTokenService::class)->revoke($token['model'], $actor);
            $this->fail('A token manager without account management was allowed to revoke a token.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('api_tokens', ['id' => $token['model']->getKey(), 'revoked_at' => null]);
        }

        try {
            app(ApiTokenService::class)->rotate($token['model'], $actor);
            $this->fail('A token manager without account management was allowed to rotate a token.');
        } catch (AuthorizationException) {
            $this->assertDatabaseHas('api_tokens', ['id' => $token['model']->getKey(), 'revoked_at' => null]);
        }
    }

    public function test_rotation_preserves_expiration_scopes_and_limits_and_is_audited(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $expiresAt = now()->addHour()->startOfSecond();
        $issued = app(ApiTokenService::class)->issue($owner, 'constrained', ['posts.view'], $expiresAt, [[
            'resource_type' => 'post',
            'resource_id' => '42',
            'permissions' => ['posts.view'],
        ]], null, [
            'allowed_ips' => ['127.0.0.1'],
            'rate_limit_per_minute' => 10,
            'operation_limit' => 3,
            'operation_window_seconds' => 60,
        ]);

        $rotated = app(ApiTokenService::class)->rotate($issued['model'], $owner);
        $fresh = $rotated['model']->fresh();

        $this->assertNotNull($fresh);
        $this->assertTrue($fresh->expires_at->equalTo($issued['model']->fresh()->expires_at));
        $this->assertSame(['127.0.0.1'], $fresh->allowed_ips);
        $this->assertSame(10, $fresh->rate_limit_per_minute);
        $this->assertSame(3, $fresh->operation_limit);
        $this->assertSame(60, $fresh->operation_window_seconds);
        $this->assertSame('post', $fresh->resource_scopes[0]['resource_type']);
        $this->assertSame('42', $fresh->resource_scopes[0]['resource_id']);
        $this->assertSame(['posts.view'], $fresh->resource_scopes[0]['permissions']);
        $this->assertNotNull($issued['model']->fresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'api_token.created', 'target_id' => (string) $fresh->getKey()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'api_token.rotated', 'target_id' => (string) $fresh->getKey()]);
    }

    public function test_expired_tokens_cannot_be_rotated(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $issued = app(ApiTokenService::class)->issue($owner, 'expired', ['posts.view'], now()->addMinute());
        $issued['model']->update(['expires_at' => now()->subSecond()]);

        $this->expectException(InvalidArgumentException::class);
        app(ApiTokenService::class)->rotate($issued['model'], $owner);
    }

    public function test_resource_scopes_cannot_exceed_token_abilities(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $this->expectException(InvalidArgumentException::class);
        app(ApiTokenService::class)->issue($owner, 'invalid-scope', ['posts.view'], null, [[
            'resource_type' => 'post',
            'resource_id' => '42',
            'permissions' => ['posts.publish'],
        ]]);
    }

    public function test_scoped_agent_token_cannot_read_another_agent(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $agent = Agent::factory()->create();
        $agent->roles()->attach(Role::where('slug', 'agent-administrator')->firstOrFail(), ['effect' => 'allow']);
        $other = Agent::factory()->create();
        $issued = app(ApiTokenService::class)->issue($agent, 'scoped-agent', ['agents.view'], null, [[
            'resource_type' => 'agent',
            'resource_id' => (string) $agent->getKey(),
            'permissions' => ['agents.view'],
        ]], $owner);

        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/agents/'.$agent->getKey())->assertOk();
        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/agents/'.$other->getKey())->assertForbidden();
    }

    private function requestWithToken(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
