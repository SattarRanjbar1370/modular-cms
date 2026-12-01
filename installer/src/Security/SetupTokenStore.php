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
        return is_file($this->paths->setupTokenFile()) && is_readable($this->paths->setupTokenFile());
    }

    public function verify(string $token): bool
    {
        if ($token === '' || ! $this->configured()) {
            return false;
        }
        $hash = file_get_contents($this->paths->setupTokenFile());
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
}
