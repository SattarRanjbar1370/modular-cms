<?php

declare(strict_types=1);

namespace Updater\Security;

use JsonException;
use RuntimeException;
use Updater\Path\PathValidator;

final readonly class JsonTrustStore implements TrustStore
{
    public function __construct(private string $path) {}

    public function find(string $keyId): ?TrustedKey
    {
        PathValidator::assertRegularFile($this->path);
        if (! is_file($this->path)) {
            throw new RuntimeException('The local updater trust store is unavailable.');
        }
        try {
            $data = json_decode((string) file_get_contents($this->path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The local updater trust store is invalid.', 0, $exception);
        }
        if (! is_array($data) || ($data['version'] ?? null) !== 1 || ! is_array($data['keys'] ?? null)) {
            throw new RuntimeException('The local updater trust store has an invalid schema.');
        }
        foreach ($data['keys'] as $key) {
            if (! is_array($key) || ! isset($key['key_id'], $key['algorithm'], $key['public_key'], $key['status'])) {
                continue;
            }
            $trusted = new TrustedKey((string) $key['key_id'], (string) $key['algorithm'], (string) $key['public_key'], (string) $key['status']);
            if ($trusted->keyId === $keyId) {
                return $trusted;
            }
        }

        return null;
    }
}
