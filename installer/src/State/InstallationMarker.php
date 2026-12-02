<?php

declare(strict_types=1);

namespace Installer\State;

use Installer\Support\PathGuard;
use Installer\Support\Paths;
use RuntimeException;

final class InstallationMarker
{
    private const CONTENT = 'MODULAR_CMS_INSTALLATION_COMPLETED_V1';

    public function __construct(private readonly Paths $paths) {}

    public function isInstalled(): bool
    {
        $directory = $this->paths->ensureStateDirectory();
        $file = $this->paths->installationMarkerFile();
        if (is_link($file)) {
            throw new RuntimeException('The installation marker cannot be a symlink.');
        }
        if (! is_file($file)) {
            return false;
        }
        PathGuard::assertWithin($directory, $file);
        $contents = file_get_contents($file);
        if ($contents === false || ! hash_equals(self::CONTENT, trim($contents))) {
            throw new RuntimeException('The installation marker is invalid.');
        }

        return true;
    }

    public function activate(): void
    {
        $directory = $this->paths->ensureStateDirectory();
        $marker = $this->paths->installationMarkerFile();
        if (is_link($marker) || file_exists($marker)) {
            throw new RuntimeException('The installation marker already exists.');
        }
        $temporary = tempnam($directory, '.installed-');
        if ($temporary === false) {
            throw new RuntimeException('The installation marker cannot be created.');
        }
        try {
            chmod($temporary, 0600);
            if (file_put_contents($temporary, self::CONTENT.PHP_EOL, LOCK_EX) === false || ! rename($temporary, $marker)) {
                throw new RuntimeException('The installation marker cannot be committed.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
