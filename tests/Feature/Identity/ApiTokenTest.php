<?php

namespace Tests\Feature\Identity;

use App\Models\Agent;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\AuthorizationService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function requestWithToken(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
