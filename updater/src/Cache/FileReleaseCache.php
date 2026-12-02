<?php

declare(strict_types=1);

namespace Updater\Cache;

use JsonException;
use RuntimeException;

final readonly class FileReleaseCache implements ReleaseCache
{
    public function __construct(private string $directory) {}

    /** @return array<string, mixed>|null */
    public function load(string $key, int $maxAgeSeconds): ?array
    {
        $file = $this->file($key);
        if (! is_file($file) || is_link($file) || (int) @filemtime($file) < time() - max(1, $maxAgeSeconds)) {
            return null;
        }
        try {
            $payload = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($payload) ? $payload : null;
    }

    /** @param array<string, mixed> $payload */
    public function store(string $key, array $payload): void
    {
        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw new RuntimeException('The updater cache directory is unavailable.');
        }
        $file = $this->file($key);
        $temporary = $file.'.'.bin2hex(random_bytes(8)).'.tmp';
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (@file_put_contents($temporary, $json, LOCK_EX) === false || ! @rename($temporary, $file)) {
                throw new RuntimeException('The updater cache could not be written.');
            }
            @chmod($file, 0600);
        } catch (JsonException $exception) {
            throw new RuntimeException('The updater cache payload is invalid.', 0, $exception);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function clear(string $key): void
    {
        $file = $this->file($key);
        if (is_file($file) && ! is_link($file)) {
            @unlink($file);
        }
    }

    private function file(string $key): string
    {
        return rtrim($this->directory, '\\/').DIRECTORY_SEPARATOR.hash('sha256', $key).'.json';
    }
}
