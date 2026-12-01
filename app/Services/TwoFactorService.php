<?php

namespace App\Services;

use App\Models\TwoFactorAuthentication;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class TwoFactorService
{
    public function __construct(private readonly SecurityEventService $events) {}

    /** @return array{secret: string, recovery_codes: list<string>} */
    public function enable(User $user, string $secret, string $code): array
    {
        if (! $this->verifyCode($secret, $code)) {
            throw new RuntimeException('The TOTP code is invalid.');
        }

        $recoveryCodes = collect(range(1, 8))->map(fn (): string => strtoupper(bin2hex(random_bytes(5))))->all();
        TwoFactorAuthentication::updateOrCreate(
            ['user_id' => $user->getKey()],
            ['secret' => $secret, 'recovery_codes' => array_map(fn (string $value): string => Hash::make($value), $recoveryCodes), 'enabled_at' => now(), 'confirmed_at' => now()],
        );
        $this->events->record('two_factor.enabled', $user, true, [], $user);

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
        $twoFactor = $user->twoFactorAuthentication;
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
    }

    public function disable(User $user): void
    {
        $user->twoFactorAuthentication?->delete();
        $this->events->record('two_factor.disabled', $user, true, [], $user);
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
}
