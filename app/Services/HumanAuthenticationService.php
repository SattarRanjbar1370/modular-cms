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
    private const TWO_FACTOR_TTL_SECONDS = 300;

    private const TWO_FACTOR_MAX_ATTEMPTS = 5;

    private const TWO_FACTOR_LOCK_SECONDS = 60;

    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly SecurityEventService $events,
    ) {}

    /** @return array{authenticated: bool, requires_two_factor: bool, two_factor_locked: bool, user: ?User} */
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

            return ['authenticated' => false, 'requires_two_factor' => false, 'two_factor_locked' => false, 'user' => null];
        }

        if ($user->twoFactorAuthentication()->whereNotNull('confirmed_at')->exists()) {
            $lockedUntil = (int) session('auth.pending_two_factor_locked_until', 0);
            if ($lockedUntil > now()->timestamp && (int) session('auth.pending_two_factor_locked_user_id', 0) === (int) $user->getKey()) {
                return ['authenticated' => false, 'requires_two_factor' => true, 'two_factor_locked' => true, 'user' => $user];
            }
            if ((int) session('auth.pending_user_id') !== (int) $user->getKey()
                || (int) session('auth.pending_two_factor_expires_at', 0) <= now()->timestamp) {
                $this->beginTwoFactorChallenge($user, $remember);
            }
            $this->events->record('human.password_verified', $user, true);

            return ['authenticated' => false, 'requires_two_factor' => true, 'two_factor_locked' => false, 'user' => $user];
        }

        $this->completeLogin($user, $remember);

        return ['authenticated' => true, 'requires_two_factor' => false, 'two_factor_locked' => false, 'user' => $user];
    }

    /** @return array{user: ?User, locked: bool} */
    public function completeTwoFactor(string $code): array
    {
        $lockedUntil = (int) session('auth.pending_two_factor_locked_until', 0);
        if ($lockedUntil > now()->timestamp) {
            return ['user' => null, 'locked' => true];
        }

        $userId = session('auth.pending_user_id');
        $expiresAt = (int) session('auth.pending_two_factor_expires_at', 0);
        $user = $userId ? User::query()->find($userId) : null;
        if (! $user || ! $user->isAccessActive() || $expiresAt <= now()->timestamp) {
            $this->clearTwoFactorChallenge();
            $this->events->record('human.two_factor_failed', $user, false, ['reason' => 'expired_or_inactive']);

            return ['user' => null, 'locked' => false];
        }

        $attempts = (int) session('auth.pending_two_factor_attempts', 0);
        if ($attempts >= self::TWO_FACTOR_MAX_ATTEMPTS) {
            $this->lockTwoFactorChallenge($user);

            return ['user' => null, 'locked' => true];
        }

        if (! $this->twoFactor->verifyForUser($user, $code)) {
            $attempts++;
            session(['auth.pending_two_factor_attempts' => $attempts]);
            $locked = $attempts >= self::TWO_FACTOR_MAX_ATTEMPTS;
            if ($locked) {
                $this->lockTwoFactorChallenge($user);
            }
            $this->events->record('human.two_factor_failed', $user, false, ['reason' => $locked ? 'attempt_limit' : 'invalid_code']);

            return ['user' => null, 'locked' => $locked];
        }

        $this->completeLogin($user, (bool) session('auth.pending_remember'));
        $this->clearTwoFactorChallenge();

        return ['user' => $user, 'locked' => false];
    }

    public function twoFactorRetryAfter(): int
    {
        return max(1, (int) session('auth.pending_two_factor_locked_until', 0) - now()->timestamp);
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

    private function beginTwoFactorChallenge(User $user, bool $remember): void
    {
        session([
            'auth.pending_user_id' => $user->getKey(),
            'auth.pending_remember' => $remember,
            'auth.pending_two_factor_expires_at' => now()->addSeconds(self::TWO_FACTOR_TTL_SECONDS)->timestamp,
            'auth.pending_two_factor_attempts' => 0,
        ]);
        session()->forget('auth.pending_two_factor_locked_until');
    }

    private function lockTwoFactorChallenge(User $user): void
    {
        session()->forget(['auth.pending_user_id', 'auth.pending_remember', 'auth.pending_two_factor_expires_at', 'auth.pending_two_factor_attempts']);
        session([
            'auth.pending_two_factor_locked_until' => now()->addSeconds(self::TWO_FACTOR_LOCK_SECONDS)->timestamp,
            'auth.pending_two_factor_locked_user_id' => $user->getKey(),
        ]);
    }

    private function clearTwoFactorChallenge(): void
    {
        session()->forget(['auth.pending_user_id', 'auth.pending_remember', 'auth.pending_two_factor_expires_at', 'auth.pending_two_factor_attempts', 'auth.pending_two_factor_locked_until', 'auth.pending_two_factor_locked_user_id']);
    }
}
