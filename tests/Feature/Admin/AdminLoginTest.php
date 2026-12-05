<?php

namespace Tests\Feature\Admin;

use App\Models\SiteOwner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_the_local_login_page_instead_of_a_missing_admin_route(): void
    {
        $this->get('/admin')
            ->assertRedirect(route('login'));

        $this->get('/login')
            ->assertOk()
            ->assertSee('ورود به پنل')
            ->assertSee('admin-assets/login.js', false)
            ->assertSee('admin-assets/auth.css', false)
            ->assertSee('data-login-form', false);
    }

    public function test_local_owner_command_creates_one_random_owner_only_in_local_environment(): void
    {
        config(['app.env' => 'local']);

        $result = $this->artisan('cms:local-owner', [
            '--email' => 'visual-owner@example.test',
            '--name' => 'Visual Owner',
        ]);

        $result->assertSuccessful()->execute();
        $this->assertSame(1, SiteOwner::query()->count());
        $owner = User::query()->where('email', 'visual-owner@example.test')->firstOrFail();
        $this->assertSame('active', $owner->status);
        $this->assertNotSame('password', $owner->getRawOriginal('password'));
        $this->assertGreaterThan(50, strlen($owner->getRawOriginal('password')));

        $secondAttempt = $this->artisan('cms:local-owner', [
            '--email' => 'second-owner@example.test',
        ]);
        $secondAttempt->assertFailed()->execute();
        $this->assertSame(1, SiteOwner::query()->count());
    }
}
