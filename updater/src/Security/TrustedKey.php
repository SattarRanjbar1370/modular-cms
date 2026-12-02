<?php

declare(strict_types=1);

namespace Updater\Security;

use InvalidArgumentException;

final readonly class TrustedKey
{
    public function __construct(public string $keyId, public string $algorithm, public string $publicKey, public string $status = 'active')
    {
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/', $keyId) || $algorithm !== 'ed25519' || ! in_array($status, ['active', 'revoked'], true)) {
            throw new InvalidArgumentException('The trusted signing key metadata is invalid.');
        }
    }
}
