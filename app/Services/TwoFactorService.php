<?php

namespace App\Services;

use App\Models\TwoFactorAuthentication;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class TwoFactorService
{
    public function __construct(private readonly SecurityEventService $events) {}

    /** @return array{secret: string, recovery_codes: list<string>} */
    public function enable(User $user, string $secret, string $code): array
    {
        $this->assertRecentAuthentication($user);
        if (! $this->verifyCode($secret, $code)) {
            $this->events->record('two_factor.enable_failed', $user, false, ['reason' => 'invalid_code']);
            $this->events->audit('two_factor.enable_failed', $user, $user, ['reason' => 'invalid_code']);
            throw new RuntimeException('The TOTP code is invalid.');
        }

        $recoveryCodes = collect(range(1, 8))->map(fn (): string => strtoupper(bin2hex(random_bytes(5))))->all();
        DB::transaction(function () use ($user, $secret, $recoveryCodes): void {
            TwoFactorAuthentication::updateOrCreate(
                ['user_id' => $user->getKey()],
                ['secret' => $secret, 'recovery_codes' => array_map(fn (string $value): string => Hash::make($value), $recoveryCodes), 'enabled_at' => now(), 'confirmed_at' => now()],
            );
        });
        $this->events->record('two_factor.enabled', $user, true, [], $user);
        $this->events->audit('two_factor.enabled', $user, $user);

        return ['secret' => $secret, 'recovery_codes' => $recoveryCodes];
    }

    public function generateSecret(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($index = 0; $index < 20; $index++) {
            $secret .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $secret;
    }

    public function verifyForUser(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $twoFactor = TwoFactorAuthentication::query()->where('user_id', $user->getKey())->lockForUpdate()->first();
            if (! $twoFactor || ! $twoFactor->confirmed_at) {
                return false;
            }
            if ($this->verifyCode((string) $twoFactor->secret, $code)) {
                return true;
            }

            $remaining = [];
            $matched = false;
            foreach ($twoFactor->recovery_codes ?? [] as $hashedCode) {
                if (! $matched && Hash::check($code, $hashedCode)) {
                    $matched = true;

                    continue;
                }
                $remaining[] = $hashedCode;
            }
            if ($matched) {
                $twoFactor->forceFill(['recovery_codes' => $remaining])->save();
            }

            return $matched;
        });
    }

    public function disable(User $user, string $code): void
    {
        $this->assertRecentAuthentication($user);
        if (! $this->verifyForUser($user, $code)) {
            $this->events->record('two_factor.disable_failed', $user, false, ['reason' => 'invalid_code']);
            $this->events->audit('two_factor.disable_failed', $user, $user, ['reason' => 'invalid_code']);
            throw new RuntimeException('The TOTP or recovery code is invalid.');
        }

        DB::transaction(function () use ($user): void {
            $user->twoFactorAuthentication?->delete();
        });
        $this->events->record('two_factor.disabled', $user, true, [], $user);
        $this->events->audit('two_factor.disabled', $user, $user);
    }

    public function codeForSecret(string $secret, ?int $timestamp = null): string
    {
        $key = $this->decodeBase32($secret);
        $counter = intdiv($timestamp ?? time(), 30);
        $binaryCounter = pack('N*', 0).pack('N*', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public function verifyCode(string $secret, string $code, int $window = 1): bool
    {
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        $timestamp = time();
        for ($offset = -$window; $offset <= $window; $offset++) {
            if (hash_equals($this->codeForSecret($secret, $timestamp + ($offset * 30)), $code)) {
                return true;
            }
        }

        return false;
    }

    private function decodeBase32(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        $buffer = 0;
        $bits = 0;
        $result = '';
        foreach (str_split($secret) as $character) {
            $position = strpos($alphabet, $character);
            if ($position === false) {
                throw new RuntimeException('Invalid TOTP secret.');
            }
            $buffer = ($buffer << 5) | $position;
            $bits += 5;
            if ($bits >= 8) {
                $bits -= 8;
                $result .= chr(($buffer >> $bits) & 0xFF);
            }
        }

        return $result;
    }

    private function assertRecentAuthentication(User $user): void
    {
        if (! app()->bound('request')) {
            throw new RuntimeException('Recent password confirmation is required.');
        }

        if (! Auth::guard('web')->user()?->is($user)
            || (int) session()->get('auth.password_confirmed_at', 0) < now()->subMinutes(15)->timestamp) {
            throw new RuntimeException('Recent password confirmation is required.');
        }
    }
}
