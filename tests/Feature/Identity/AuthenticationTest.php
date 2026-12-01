<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Services\OwnershipService;
use App\Services\TwoFactorService;
use App\Services\UserAccountService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_human_can_login_view_me_and_logout(): void
    {
        $user = User::factory()->create(['email' => 'human@example.test', 'password' => 'password']);

        $response = $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password']);
        $response->assertOk()->assertJsonPath('user.email', $user->email);
        $this->getJson('/auth/me')->assertOk()->assertJsonPath('user.id', $user->id);

        $this->postJson('/auth/logout')->assertOk();
        $this->getJson('/auth/me')->assertUnauthorized();
    }

    public function test_totp_and_one_time_recovery_code_complete_login(): void
    {
        $user = User::factory()->create(['email' => 'totp@example.test', 'password' => 'password']);
        $twoFactor = app(TwoFactorService::class);
        $secret = $twoFactor->generateSecret();
        $this->actingAs($user);
        session(['auth.password_confirmed_at' => now()->timestamp]);
        $enabled = $twoFactor->enable($user, $secret, $twoFactor->codeForSecret($secret));
        $this->postJson('/auth/logout')->assertOk();

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(202)
            ->assertJson(['requires_two_factor' => true]);
        $this->postJson('/auth/2fa/verify', ['code' => $enabled['recovery_codes'][0]])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
        $this->assertCount(7, $user->fresh()->twoFactorAuthentication->recovery_codes);
    }

    public function test_two_factor_challenge_expires_in_attempts_and_cannot_be_reset_by_login(): void
    {
        $user = User::factory()->create(['email' => 'locked-totp@example.test', 'password' => 'password']);
        $twoFactor = app(TwoFactorService::class);
        $secret = $twoFactor->generateSecret();
        $this->actingAs($user);
        session(['auth.password_confirmed_at' => now()->timestamp]);
        $twoFactor->enable($user, $secret, $twoFactor->codeForSecret($secret));
        $this->postJson('/auth/logout')->assertOk();

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(202);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/auth/2fa/verify', ['code' => '999999'])->assertUnauthorized();
        }

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(202);
        $this->postJson('/auth/2fa/verify', ['code' => '999999'])->assertStatus(429);
        $this->postJson('/auth/2fa/verify', ['code' => '999999'])->assertStatus(429);
    }

    public function test_disabling_two_factor_requires_recent_password_confirmation_and_second_factor(): void
    {
        $user = User::factory()->create(['email' => 'disable-totp@example.test', 'password' => 'password']);
        $twoFactor = app(TwoFactorService::class);
        $secret = $twoFactor->generateSecret();
        $this->actingAs($user);
        session(['auth.password_confirmed_at' => now()->timestamp]);
        $enabled = $twoFactor->enable($user, $secret, $twoFactor->codeForSecret($secret));

        $this->postJson('/auth/2fa/disable', ['code' => '999999'])->assertStatus(422);
        $this->assertNotNull($user->fresh()->twoFactorAuthentication);
        $this->postJson('/auth/2fa/disable', ['code' => $enabled['recovery_codes'][0]])->assertOk();
        $this->assertNull($user->fresh()->twoFactorAuthentication);
    }

    public function test_suspended_user_cannot_use_an_existing_web_session(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $user = User::factory()->create(['email' => 'suspended@example.test', 'password' => 'password']);

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        app(UserAccountService::class)->suspend($owner, $user);

        $this->getJson('/auth/me')->assertUnauthorized();
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $email = 'limited@example.test';
        User::factory()->create(['email' => $email, 'password' => 'password']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/auth/login', ['email' => $email, 'password' => 'wrong'])->assertUnauthorized();
        }
        $this->postJson('/auth/login', ['email' => $email, 'password' => 'wrong'])->assertStatus(429);
    }
}
