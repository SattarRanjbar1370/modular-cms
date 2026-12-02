<?php

declare(strict_types=1);

namespace Updater\Path;

final class PathValidator
{
    public static function relative(string $path): string
    {
        if ($path === '' || preg_match('/[\x00-\x1F\x7F]/', $path) === 1 || str_contains($path, '\\') || str_contains($path, ':') || str_starts_with($path, '/')) {
            throw new PathValidationException('The package path is not portable or safe.');
        }
        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..' || preg_match('/[<>:"|?*]/', $part) === 1 || preg_match('/[. ]$/', $part) === 1 || self::isWindowsReservedName($part)) {
                throw new PathValidationException('The package path contains an unsafe component.');
            }
        }

        return implode('/', $parts);
    }

    /** @param list<string> $paths @return list<string> */
    public static function unique(array $paths): array
    {
        $normalized = array_map(self::relative(...), $paths);
        $keys = array_map(self::key(...), $normalized);
        foreach ($keys as $index => $key) {
            foreach ($keys as $otherIndex => $other) {
                if ($index === $otherIndex || $key === $other) {
                    continue;
                }
                if (str_starts_with($key, $other.'/') || str_starts_with($other, $key.'/')) {
                    throw new PathValidationException('Package paths contain duplicate or file-directory collisions.');
                }
            }
        }

        if (count(array_unique($keys)) !== count($keys)) {
            throw new PathValidationException('Package paths contain duplicates.');
        }

        return $normalized;
    }

    public static function key(string $path): string
    {
        return strtolower(self::relative($path));
    }

    public static function assertRegularFile(string $path): void
    {
        self::assertNoSymlinkComponents($path);
        if (! is_file($path)) {
            throw new PathValidationException('The package source is not a regular file.');
        }
        $stat = @stat($path);
        if (is_array($stat) && isset($stat['nlink']) && (int) $stat['nlink'] > 1) {
            throw new PathValidationException('Hard-linked package sources are not accepted.');
        }
    }

    public static function assertPrivateFile(string $path, string $projectRoot): void
    {
        self::assertRegularFile($path);
        $file = realpath($path);
        $public = realpath(rtrim($projectRoot, '\\/').DIRECTORY_SEPARATOR.'public');
        if ($file === false || $public !== false && self::within($public, $file)) {
            throw new PathValidationException('The package source must not be inside the public document root.');
        }
    }

    public static function assertNoSymlinkComponents(string $path): void
    {
        $current = $path;
        while (true) {
            if (is_link($current)) {
                throw new PathValidationException('Symlinked package paths are not accepted.');
            }
            $parent = dirname($current);
            if ($parent === $current) {
                return;
            }
            $current = $parent;
        }
    }

    public static function within(string $base, string $candidate): bool
    {
        $base = rtrim(str_replace('\\', '/', realpath($base) ?: $base), '/');
        $candidate = rtrim(str_replace('\\', '/', realpath($candidate) ?: $candidate), '/');

        return strcasecmp($candidate, $base) === 0 || str_starts_with(strtolower($candidate), strtolower($base).'/');
    }

    private static function isWindowsReservedName(string $part): bool
    {
        $name = strtoupper((string) preg_replace('/\..*$/', '', $part));

        return in_array($name, ['CON', 'PRN', 'AUX', 'NUL'], true) || preg_match('/^(COM|LPT)[1-9]$/', $name) === 1;
    }
}
