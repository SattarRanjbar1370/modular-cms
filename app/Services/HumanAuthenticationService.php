<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class HumanAuthenticationService
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SecurityEventService $events,
    ) {}

    /** @return array{authenticated: bool, requires_two_factor: bool, user: ?User} */
    public function login(string $email, string $password, bool $remember = false): array
    {
        $user = User::query()->where('email', Str::lower($email))->first();
        if (! $user || ! Hash::check($password, (string) $user->password) || ! $user->isAccessActive()) {
            if ($user) {
                $user->increment('failed_login_count');
                $this->events->record('human.login_failed', $user, false, ['reason' => $user->isAccessActive() ? 'invalid_credentials' : 'inactive_account']);
            } else {
                $this->events->record('human.login_failed', null, false, ['reason' => 'invalid_credentials']);
            }

            return ['authenticated' => false, 'requires_two_factor' => false, 'user' => null];
        }

        if ($user->twoFactorAuthentication()->whereNotNull('confirmed_at')->exists()) {
            session([
                'auth.pending_user_id' => $user->getKey(),
                'auth.pending_remember' => $remember,
            ]);
            $this->events->record('human.password_verified', $user, true);

            return ['authenticated' => false, 'requires_two_factor' => true, 'user' => $user];
        }

        $this->completeLogin($user, $remember);

        return ['authenticated' => true, 'requires_two_factor' => false, 'user' => $user];
    }

    public function completeTwoFactor(string $code): ?User
    {
        $userId = session('auth.pending_user_id');
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user || ! $user->isAccessActive() || ! $this->twoFactor->verifyForUser($user, $code)) {
            $this->events->record('human.two_factor_failed', $user, false);

            return null;
        }

        $this->completeLogin($user, (bool) session('auth.pending_remember'));
        session()->forget(['auth.pending_user_id', 'auth.pending_remember']);

        return $user;
    }

    public function logout(): void
    {
        $user = Auth::guard('web')->user();
        if ($user instanceof User) {
            $this->events->record('human.logout', $user);
        }
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
    }

    public function confirmPassword(User $user, string $password): bool
    {
        if (! Hash::check($password, (string) $user->password)) {
            $this->events->record('human.password_confirmation_failed', $user, false);

            return false;
        }

        session(['auth.password_confirmed_at' => now()->timestamp]);
        $this->events->record('human.password_confirmed', $user);

        return true;
    }

    public function changePassword(User $user, string $password): void
    {
        $user->forceFill(['password' => Hash::make($password)])->save();
        $user->apiTokens()->update(['revoked_at' => now()]);
        DB::table('sessions')->where('user_id', $user->getKey())->delete();
        $this->events->audit('user.password_changed', $user, $user);
    }

    public function sendPasswordResetLink(string $email): string
    {
        return Password::broker('users')->sendResetLink(['email' => Str::lower($email)]);
    }

    public function resetPassword(array $credentials): string
    {
        return Password::broker('users')->reset(
            $credentials,
            function (User $user, string $password): void {
                $this->changePassword($user, $password);
            },
        );
    }

    private function completeLogin(User $user, bool $remember): void
    {
        Auth::guard('web')->login($user, $remember);
        session()->regenerate();
        $user->forceFill([
            'failed_login_count' => 0,
            'last_login_at' => now(),
            'last_login_ip' => request()->ip(),
        ])->save();
        $this->events->record('human.login_succeeded', $user);
    }
}
