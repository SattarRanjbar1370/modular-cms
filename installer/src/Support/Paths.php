<?php

declare(strict_types=1);

namespace Installer\Support;

use RuntimeException;

final class Paths
{
    public function __construct(private readonly string $projectRoot) {}

    public function projectRoot(): string
    {
        $root = realpath($this->projectRoot);
        if ($root === false) {
            throw new RuntimeException('The project root is unavailable.');
        }

        return $root;
    }

    public function publicRoot(): string
    {
        return $this->projectRoot().DIRECTORY_SEPARATOR.'public';
    }

    public function stateDirectory(): string
    {
        return $this->projectRoot().DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'installer';
    }

    public function sessionsDirectory(): string
    {
        return $this->stateDirectory().DIRECTORY_SEPARATOR.'sessions';
    }

    public function setupTokenFile(): string
    {
        return $this->stateDirectory().DIRECTORY_SEPARATOR.'setup-token.hash';
    }

    public function stateFile(): string
    {
        return $this->stateDirectory().DIRECTORY_SEPARATOR.'state.json';
    }

    public function installationJournalFile(): string
    {
        return $this->stateDirectory().DIRECTORY_SEPARATOR.'installation.pending.json';
    }

    public function environmentFile(): string
    {
        return $this->projectRoot().DIRECTORY_SEPARATOR.'.env';
    }

    public function installationMarkerFile(): string
    {
        return $this->stateDirectory().DIRECTORY_SEPARATOR.'installed.marker';
    }

    public function loginAttemptsFile(): string
    {
        return $this->stateDirectory().DIRECTORY_SEPARATOR.'login-attempts.json';
    }

    public function lockFile(): string
    {
        return $this->stateDirectory().DIRECTORY_SEPARATOR.'install.lock';
    }

    public function ensureStateDirectory(): string
    {
        $directory = $this->stateDirectory();
        if (is_link($directory)) {
            throw new RuntimeException('Installer state cannot be stored through a symlink.');
        }
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException('The installer state directory cannot be created.');
        }
        if (! is_dir($directory) || ! is_writable($directory)) {
            throw new RuntimeException('The installer state directory is not writable.');
        }

        return PathGuard::assertWithin($this->projectRoot().DIRECTORY_SEPARATOR.'storage', $directory);
    }
}
