<?php

declare(strict_types=1);

namespace Installer\Support;

use RuntimeException;

final class PathGuard
{
    public static function isWithin(string $base, string $candidate): bool
    {
        $base = self::normalize($base);
        $candidate = self::normalize($candidate);

        return $candidate === $base || str_starts_with($candidate, $base.'/');
    }

    public static function normalizeForComparison(string $path): string
    {
        return self::normalize($path);
    }

    public static function assertWithin(string $base, string $candidate): string
    {
        if (self::hasSymlinkComponent($base) || self::hasSymlinkComponent($candidate)) {
            throw new RuntimeException('Symlinked paths are not accepted for installer state.');
        }
        $resolvedBase = realpath($base);
        if ($resolvedBase === false) {
            throw new RuntimeException('The protected base path is unavailable.');
        }
        $resolvedCandidate = realpath($candidate);
        if ($resolvedCandidate === false || ! self::isWithin($resolvedBase, $resolvedCandidate)) {
            throw new RuntimeException('The requested path is outside the protected directory.');
        }

        return $resolvedCandidate;
    }

    private static function hasSymlinkComponent(string $path): bool
    {
        $current = $path;
        while (true) {
            if (is_link($current)) {
                return true;
            }
            $parent = dirname($current);
            if ($parent === $current) {
                return false;
            }
            $current = $parent;
        }
    }

    private static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = rtrim($path, '/');

        return strtolower($path === '' ? '/' : $path);
    }
}
