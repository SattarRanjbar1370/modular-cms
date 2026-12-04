<?php

declare(strict_types=1);

namespace Updater\Backup;

use Updater\Path\PathValidator;

final class BackupHealthChecker
{
    public function verify(string $backupPath, ?BackupManifest $expected = null): BackupManifest
    {
        PathValidator::assertNoSymlinkComponents($backupPath);
        if (! is_dir($backupPath) || is_link($backupPath)) {
            throw new BackupException('The backup directory is unavailable.');
        }
        $manifestPath = $backupPath.DIRECTORY_SEPARATOR.'manifest.json';
        PathValidator::assertRegularFile($manifestPath);
        $manifest = BackupManifest::fromJson((string) file_get_contents($manifestPath));
        if ($expected !== null && $manifest->toArray() !== $expected->toArray()) {
            throw new BackupException('The backup manifest changed during verification.');
        }
        foreach ($manifest->files() as $file) {
            $path = $this->storedFilePath($backupPath, $file['path'], $file['root']);
            $this->verifyFile($path, $file['size'], $file['sha256']);
        }
        $database = $manifest->database();
        $databasePath = $backupPath.DIRECTORY_SEPARATOR.$database['file'];
        $this->verifyFile($databasePath, $database['size'], $database['sha256']);
        if (! is_file($databasePath) || ! str_starts_with((string) file_get_contents($databasePath, false, null, 0, 64), '-- Modular CMS PDO backup format 1')) {
            throw new BackupException('The database backup header is invalid.');
        }

        return $manifest;
    }

    private function storedFilePath(string $backupPath, string $relative, string $root): string
    {
        $prefix = $root === 'document_root' ? '__document_root__'.DIRECTORY_SEPARATOR : '';

        return $backupPath.DIRECTORY_SEPARATOR.'files'.DIRECTORY_SEPARATOR.$prefix.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function verifyFile(string $path, int $size, string $sha256): void
    {
        PathValidator::assertRegularFile($path);
        if ((int) filesize($path) !== $size || ! hash_equals(strtolower($sha256), strtolower((string) hash_file('sha256', $path)))) {
            throw new BackupException('The backup checksum or size is invalid.');
        }
    }
}
