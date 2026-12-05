<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\HumanAuthenticationService;
use App\Services\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

class AuthenticationController extends Controller
{
    public function __construct(
        private readonly HumanAuthenticationService $authentication,
        private readonly TwoFactorService $twoFactor,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);
        $key = mb_strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Too many login attempts.'], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        $result = $this->authentication->login($data['email'], $data['password'], (bool) ($data['remember'] ?? false));
        if (! $result['authenticated'] && ! $result['requires_two_factor']) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'The provided credentials are invalid.'], 401);
        }

        if ($result['two_factor_locked']) {
            return response()->json(['message' => 'The two-factor challenge is temporarily locked.'], 429)
                ->header('Retry-After', (string) $this->authentication->twoFactorRetryAfter());
        }

        if ($result['requires_two_factor']) {
            RateLimiter::hit($key, 60);

            return response()->json(['requires_two_factor' => true], 202);
        }

        RateLimiter::clear($key);

        return response()->json(['user' => $this->userPayload($result['user'])]);
    }

    public function verifyTwoFactor(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'min:6', 'max:20']]);
        $result = $this->authentication->completeTwoFactor($data['code']);
        if (! $result['user']) {
            if ($result['locked']) {
                return response()->json(['message' => 'The two-factor challenge is temporarily locked.'], 429)
                    ->header('Retry-After', (string) $this->authentication->twoFactorRetryAfter());
            }

            return response()->json(['message' => 'The two-factor code is invalid.'], 401);
        }

        return response()->json(['user' => $this->userPayload($result['user'])]);
    }

    public function logout(): JsonResponse
    {
        $this->authentication->logout();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(): JsonResponse
    {
        return response()->json(['user' => $this->userPayload(Auth::guard('web')->user())]);
    }

    public function confirmPassword(Request $request): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);
        $data = $request->validate(['password' => ['required', 'string']]);
        if (! $this->authentication->confirmPassword($user, $data['password'])) {
            return response()->json(['message' => 'The password is invalid.'], 422);
        }

        return response()->json(['confirmed' => true]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);
        $data = $request->validate(['password' => ['required', 'string', 'min:12', 'confirmed']]);
        $this->authentication->changePassword($user, $data['password']);

        return response()->json(['message' => 'Password changed.']);
    }

    public function setupTwoFactor(Request $request): JsonResponse
    {
        abort_unless($request->user('web') instanceof User, 401);

        return response()->json(['secret' => $this->twoFactor->generateSecret()]);
    }

    public function enableTwoFactor(Request $request): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);
        $data = $request->validate(['secret' => ['required', 'string'], 'code' => ['required', 'digits:6']]);
        try {
            $result = $this->twoFactor->enable($user, $data['secret'], $data['code']);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The TOTP code is invalid.'], 422);
        }

        return response()->json(['enabled' => true, 'secret' => $result['secret'], 'recovery_codes' => $result['recovery_codes']]);
    }

    public function disableTwoFactor(Request $request): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);
        $data = $request->validate(['code' => ['required', 'string', 'min:6', 'max:20']]);
        try {
            $this->twoFactor->disable($user, $data['code']);
        } catch (\RuntimeException) {
            return response()->json(['message' => 'The TOTP or recovery code is invalid.'], 422);
        }

        return response()->json(['enabled' => false]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);

        return response()->json(['sessions' => DB::table('sessions')->where('user_id', $user->getKey())->get(['id', 'ip_address', 'user_agent', 'last_activity'])]);
    }

    public function revokeSession(Request $request, string $sessionId): JsonResponse
    {
        $user = $request->user('web');
        abort_unless($user instanceof User, 401);
        DB::table('sessions')->where('id', $sessionId)->where('user_id', $user->getKey())->delete();

        return response()->json(['revoked' => true]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $status = $this->authentication->sendPasswordResetLink($data['email']);

        return response()->json(['status' => __($status)]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        $status = $this->authentication->resetPassword($data);

        return $status === Password::PASSWORD_RESET
            ? response()->json(['status' => __($status)])
            : response()->json(['message' => __($status)], 422);
    }

    /** @return array<string, mixed> */
    private function userPayload(?User $user): array
    {
        if (! $user) {
            return [];
        }

        return [...$user->only(['id', 'name', 'email', 'status', 'access_expires_at', 'last_login_at', 'last_login_ip']),
            'two_factor_enabled' => $user->twoFactorAuthentication()->whereNotNull('enabled_at')->exists()];
    }
}
