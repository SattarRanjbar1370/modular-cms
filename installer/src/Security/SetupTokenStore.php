<?php

declare(strict_types=1);

namespace Installer\Security;

use Installer\Support\Paths;
use RuntimeException;

final class SetupTokenStore
{
    public function __construct(private readonly Paths $paths) {}

    public function configured(): bool
    {
        try {
            $this->paths->ensureStateDirectory();
        } catch (RuntimeException) {
            return false;
        }
        $file = $this->paths->setupTokenFile();

        return ! is_link($file) && is_file($file) && is_readable($file);
    }

    public function verify(string $token): bool
    {
        if ($token === '' || ! $this->configured()) {
            return false;
        }
        $file = $this->paths->setupTokenFile();
        if (is_link($file)) {
            return false;
        }
        $hash = file_get_contents($file);
        if ($hash === false) {
            return false;
        }

        return password_verify($token, trim($hash));
    }

    public function writeHash(string $hash): void
    {
        $directory = $this->paths->ensureStateDirectory();
        $temporary = tempnam($directory, '.token-');
        if ($temporary === false) {
            throw new RuntimeException('The setup token hash cannot be created.');
        }
        try {
            chmod($temporary, 0600);
            if (file_put_contents($temporary, trim($hash).PHP_EOL, LOCK_EX) === false || ! rename($temporary, $this->paths->setupTokenFile())) {
                throw new RuntimeException('The setup token hash cannot be stored.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function invalidate(): void
    {
        $this->paths->ensureStateDirectory();
        $file = $this->paths->setupTokenFile();
        if (is_link($file) || (file_exists($file) && ! is_file($file))) {
            throw new RuntimeException('The setup token hash cannot be invalidated safely.');
        }
        if (is_file($file) && ! unlink($file)) {
            throw new RuntimeException('The setup token hash cannot be invalidated.');
        }
    }
}
