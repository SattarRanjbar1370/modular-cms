<?php

declare(strict_types=1);

namespace Installer\Support;

use RuntimeException;

final class JsonFileStore
{
    public function __construct(private readonly string $file, private readonly Paths $paths) {}

    /** @return array<string, mixed> */
    public function read(array $default = []): array
    {
        if (! is_file($this->file)) {
            return $default;
        }
        PathGuard::assertWithin($this->paths->stateDirectory(), $this->file);
        $contents = file_get_contents($this->file);
        if ($contents === false || trim($contents) === '') {
            return $default;
        }
        $decoded = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new RuntimeException('Installer state is invalid.');
        }

        return $decoded;
    }

    /** @param array<string, mixed> $value */
    public function write(array $value): void
    {
        $directory = $this->paths->ensureStateDirectory();
        $encoded = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $temporary = tempnam($directory, '.installer-');
        if ($temporary === false) {
            throw new RuntimeException('A temporary installer file could not be created.');
        }
        try {
            chmod($temporary, 0640);
            $handle = fopen($temporary, 'wb');
            if ($handle === false || fwrite($handle, $encoded) === false) {
                throw new RuntimeException('Installer state could not be written.');
            }
            fflush($handle);
            fclose($handle);
            if (! rename($temporary, $this->file)) {
                throw new RuntimeException('Installer state could not be committed atomically.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
