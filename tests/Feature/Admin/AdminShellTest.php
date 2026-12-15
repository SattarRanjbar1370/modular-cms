<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_owner_can_open_the_rtl_admin_shell(): void
    {
        $owner = User::factory()->create(['name' => 'مالک سایت']);
        app(OwnershipService::class)->establish($owner);

        $response = $this->actingAs($owner)->get('/admin');

        $response->assertOk()
            ->assertSee('data-admin-shell', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee('Modular CMS')
            ->assertSee('admin-assets/admin.css', false)
            ->assertSee('data-theme-toggle', false)
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('data-logout-form', false)
            ->assertSee('data-comments-template', false)
            ->assertSee('data-messages-template', false)
            ->assertSee('data-settings-template', false)
            ->assertSee('data-admin-route="updates"', false)
            ->assertSee('data-admin-route="system"', false);
    }

    public function test_users_route_renders_identity_workspace_and_initial_spa_route(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        $this->actingAs($owner)->get('/admin?view=users')->assertOk()
            ->assertSee('data-identity-template', false)
            ->assertSee('بخش‌های هویت و امنیت')
            ->assertSee('data-shell-create', false);

        $script = file_get_contents(public_path('admin-assets/admin.js'));
        $this->assertStringContainsString("document.querySelector('[data-page-document-title]')", $script);
    }

    public function test_navigation_is_filtered_by_effective_permissions(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $viewer = User::factory()->create(['name' => 'بازدیدکننده']);
        app(AccessManagementService::class)->assignRole($owner, $viewer, Role::where('slug', 'viewer')->firstOrFail());

        $response = $this->actingAs($viewer)->get('/admin');

        $response->assertOk()
            ->assertSee('data-admin-route="posts"', false)
            ->assertDontSee('data-admin-permission="users.view"', false)
            ->assertDontSee('data-admin-permission="settings.view"', false);
    }

    public function test_account_without_a_panel_permission_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_navigation_assets_define_history_theme_toasts_and_live_polling(): void
    {
        $script = file_get_contents(public_path('admin-assets/admin.js'));

        $this->assertIsString($script);
        $this->assertStringContainsString('history.pushState', $script);
        $this->assertStringContainsString('popstate', $script);
        $this->assertStringContainsString('modular-cms-admin-theme', file_get_contents(public_path('admin-assets/theme.js')));
        $this->assertStringContainsString('3000', $script);
        $this->assertStringContainsString('enabled: true', $script);
        $this->assertStringContainsString('visibilitychange', $script);
        $this->assertStringContainsString('data-live-feed-url', file_get_contents(resource_path('views/admin/shell.blade.php')));
        $this->assertStringContainsString('data-logout-form', $script);
        $this->assertStringContainsString('history.go(historyIndex - destinationIndex)', $script);
        $this->assertStringContainsString('[data-identity-form][data-dirty="true"]', $script);
        $this->assertStringContainsString('sequence !== loadSequence', $script);
        $this->assertStringContainsString('data-list-page', $script);
        $this->assertStringContainsString('event.target.closest(\'[data-more-menu], [data-more-toggle]\')', $script);
        $this->assertLessThan(strpos($script, 'history.replaceState'), strpos($script, 'var routes ='));

        $styles = file_get_contents(public_path('admin-assets/admin.css'));
        $this->assertStringContainsString('.theme-icon-dark { display: none; }', $styles);
        $this->assertStringContainsString('.more-menu { position: fixed; z-index: 31; left: 20px; right: auto;', $styles);
    }
}
