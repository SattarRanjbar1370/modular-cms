<?php

declare(strict_types=1);

namespace Updater\Security;

final class ArrayTrustStore implements TrustStore
{
    /** @var array<string, TrustedKey> */
    private array $keys = [];

    /** @param list<TrustedKey> $keys */
    public function __construct(array $keys)
    {
        foreach ($keys as $key) {
            $this->keys[$key->keyId] = $key;
        }
    }

    public function find(string $keyId): ?TrustedKey
    {
        return $this->keys[$keyId] ?? null;
    }
}
