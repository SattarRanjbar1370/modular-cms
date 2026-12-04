<?php

declare(strict_types=1);

namespace Updater\Recovery;

use Updater\Backup\BackupManifest;
use Updater\Path\DocumentRootResolver;
use Updater\Path\PathValidator;

final class FileRecovery
{
    public function restore(BackupManifest $manifest, string $backupPath, string $projectRoot, ?string $documentRoot = null): void
    {
        foreach ($manifest->files() as $file) {
            $relative = PathValidator::relative($file['path']);
            $source = $this->storedPath($backupPath, $relative, $file['root']);
            PathValidator::assertRegularFile($source);
            if ((int) filesize($source) !== $file['size'] || ! hash_equals($file['sha256'], strtolower((string) hash_file('sha256', $source)))) {
                throw new RecoveryException('A file in the backup failed integrity verification.');
            }
            $target = $this->targetPath($projectRoot, $relative, $file['root'], $documentRoot);
            PathValidator::assertNoSymlinkComponents($target);
            if (is_link($target)) {
                throw new RecoveryException('Recovery cannot replace a symlinked path.');
            }
            $parent = dirname($target);
            if (! is_dir($parent) && ! @mkdir($parent, 0750, true) && ! is_dir($parent)) {
                throw new RecoveryException('The recovery target directory cannot be created.');
            }
            $temporary = $target.'.restore.'.bin2hex(random_bytes(8));
            $this->copy($source, $temporary);
            if (! @rename($temporary, $target)) {
                @unlink($temporary);
                throw new RecoveryException('A recovered file could not be committed atomically.');
            }
            @chmod($target, $file['mode']);
        }
        foreach ($manifest->removableFiles() as $file) {
            $target = $this->targetPath($projectRoot, $file['path'], $file['root'], $documentRoot);
            if (! file_exists($target)) {
                continue;
            }
            if (is_link($target) || ! is_file($target)) {
                throw new RecoveryException('A rollback file is not a regular file.');
            }
            if ((int) filesize($target) !== $file['size'] || ! hash_equals($file['sha256'], strtolower((string) hash_file('sha256', $target)))) {
                throw new RecoveryException('A new file changed after the update and cannot be removed safely.');
            }
            if (! @unlink($target)) {
                throw new RecoveryException('A new update file could not be removed safely.');
            }
        }
    }

    private function storedPath(string $backupPath, string $relative, string $root): string
    {
        $prefix = $root === 'document_root' ? '__document_root__'.DIRECTORY_SEPARATOR : '';

        return rtrim($backupPath, '\\/').DIRECTORY_SEPARATOR.'files'.DIRECTORY_SEPARATOR.$prefix.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function targetPath(string $projectRoot, string $relative, string $root, ?string $documentRoot): string
    {
        if ($root === 'document_root') {
            if ($documentRoot === null) {
                throw new RecoveryException('The real document root is required for this backup.');
            }
            $base = DocumentRootResolver::resolve($projectRoot, $documentRoot);
        } else {
            $base = $projectRoot;
        }

        return rtrim($base, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, PathValidator::relative($relative));
    }

    private function copy(string $source, string $target): void
    {
        PathValidator::assertNoSymlinkComponents($target);
        $input = @fopen($source, 'rb');
        $output = @fopen($target, 'xb');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            throw new RecoveryException('A recovered file could not be opened.');
        }
        try {
            while (! feof($input)) {
                $chunk = fread($input, 8192);
                if ($chunk === false) {
                    throw new RecoveryException('A recovered file read was interrupted.');
                }
                if ($chunk !== '' && fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new RecoveryException('A recovered file write was interrupted.');
                }
            }
            fflush($output);
            @chmod($target, 0600);
        } finally {
            fclose($input);
            fclose($output);
        }
    }
}
