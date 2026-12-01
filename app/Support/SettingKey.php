<?php

namespace App\Support;

use InvalidArgumentException;

final class SettingKey
{
    /** @return array{namespace: string, key: string} */
    public static function parts(string $key): array
    {
        $normalized = strtolower(trim($key));
        if (! preg_match('/^([a-z][a-z0-9_-]*(?::[a-z0-9_-]+)?)\.([a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*)$/', $normalized, $matches)) {
            throw new InvalidArgumentException('Setting keys must use the namespace.name format.');
        }

        return ['namespace' => $matches[1], 'key' => $normalized];
    }

    public static function normalize(string $key): string
    {
        return self::parts($key)['key'];
    }

    public static function normalizeNamespace(string $namespace): string
    {
        $normalized = strtolower(trim($namespace));
        if (! preg_match('/^[a-z][a-z0-9_-]*(?::[a-z0-9_-]+)?$/', $normalized)) {
            throw new InvalidArgumentException('Setting namespaces must use a stable slug format.');
        }

        return $normalized;
    }

    public static function assertNamespace(string $key, string $namespace): void
    {
        if (self::parts($key)['namespace'] !== self::normalizeNamespace($namespace)) {
            throw new InvalidArgumentException('The setting key and namespace do not match.');
        }
    }
}
