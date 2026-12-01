<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Services\TwoFactorService;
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
        $enabled = $twoFactor->enable($user, $secret, $twoFactor->codeForSecret($secret));

        $this->postJson('/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(202)
            ->assertJson(['requires_two_factor' => true]);
        $this->postJson('/auth/2fa/verify', ['code' => $enabled['recovery_codes'][0]])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
        $this->assertCount(7, $user->fresh()->twoFactorAuthentication->recovery_codes);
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
