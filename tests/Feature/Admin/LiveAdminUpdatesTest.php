<?php

namespace Tests\Feature\Admin;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\ApiTokenService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveAdminUpdatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_change_feed_returns_a_cursor_and_only_authorized_domains(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        AuditLog::query()->create(['action' => 'post.updated', 'target_type' => 'App\\Models\\Post', 'target_id' => '42']);
        AuditLog::query()->create(['action' => 'setting.updated', 'target_type' => 'App\\Models\\Setting', 'target_id' => '1']);

        $response = $this->actingAs($owner)->getJson('/admin/changes?cursor=0');

        $response->assertOk()
            ->assertJsonStructure(['cursor', 'has_more', 'changes' => [['domain', 'action', 'occurred_at']]])
            ->assertJsonPath('changes.0.domain', 'posts')
            ->assertJsonMissingPath('changes.0.target_id');
        $cursor = (int) $response->json('cursor');

        $this->actingAs($owner)->getJson('/admin/changes?cursor='.$cursor)
            ->assertOk()
            ->assertJsonCount(0, 'changes');
    }

    public function test_change_feed_does_not_leak_settings_to_a_content_viewer(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $viewer = User::factory()->create();
        app(AccessManagementService::class)->assignRole($owner, $viewer, Role::where('slug', 'viewer')->firstOrFail());
        AuditLog::query()->create(['action' => 'post.updated']);
        AuditLog::query()->create(['action' => 'setting.updated']);

        $response = $this->actingAs($viewer)->getJson('/admin/changes?cursor=0');

        $response->assertOk()
            ->assertJsonPath('changes.0.domain', 'posts')
            ->assertJsonMissing(['domain' => 'settings'])
            ->assertJsonMissingPath('updater_revision');
    }

    public function test_api_actor_can_read_the_same_feed_only_with_audit_permission(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $agent = Agent::factory()->create(['responsible_user_id' => $owner->getKey()]);
        app(AccessManagementService::class)->setDirectPermission($owner, $agent, Permission::where('slug', 'audit.view')->firstOrFail());
        $token = app(ApiTokenService::class)->issue($agent, 'feed-reader', ['audit.view'], null, null, $owner)['plain_text_token'];
        AuditLog::query()->create(['action' => 'two_factor.enabled']);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/admin/changes?cursor=0')
            ->assertOk()
            ->assertJsonPath('changes.0.domain', 'security');
    }

    public function test_change_feed_rejects_a_malformed_cursor(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        $this->actingAs($owner)->getJson('/admin/changes?cursor=not-a-number')->assertUnprocessable();
    }

    public function test_dashboard_summary_exposes_current_safe_counts(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        $this->actingAs($owner)->getJson('/admin/dashboard')
            ->assertOk()
            ->assertJsonStructure(['posts', 'active_users', 'pending_comments', 'unread_messages', 'health' => ['status', 'checks']]);
    }
}
