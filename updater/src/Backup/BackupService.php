<?php

declare(strict_types=1);

namespace Updater\Backup;

use PDO;
use Throwable;
use Updater\Audit\AuditLogger;
use Updater\Database\PdoDatabaseBackup;
use Updater\Disk\DiskSpaceChecker;
use Updater\Operation\OperationLock;
use Updater\Operation\OperationState;
use Updater\Operation\OperationStateStore;
use Updater\Package\EnvironmentPreflight;
use Updater\Package\VerifiedPackage;
use Updater\Package\ZipPackageValidator;
use Updater\Path\DocumentRootResolver;
use Updater\Path\PathValidator;
use Updater\Security\ProtectedPathPolicy;
use Updater\Version\VersionCatalog;

final class BackupService
{
    /** @var list<string> */
    private const FIXED_FILES = ['.env', 'config/version.php'];

    /** @var list<string> */
    private const PRESERVED_DIRECTORIES = [
        'storage/app',
        'public/storage',
        'public_html/storage',
        'public_html/uploads',
        'public_html/media',
        'themes',
        'resources/themes',
    ];

    public function __construct(
        private readonly OperationStateStore $states,
        private readonly OperationLock $lock,
        private readonly AuditLogger $audit,
        private readonly DiskSpaceChecker $disk,
        private readonly ZipPackageValidator $validator,
        private readonly PdoDatabaseBackup $database,
        private readonly BackupHealthChecker $health,
        private readonly ProtectedPathPolicy $protectedPaths,
        private readonly VersionCatalog $installed,
        private readonly EnvironmentPreflight $environmentPreflight,
        private readonly string $projectRoot,
        private readonly string $backupRoot,
        private readonly ?string $documentRoot = null,
    ) {}

    public function create(VerifiedPackage $package, PDO $pdo, string $databaseName): BackupArtifact
    {
        $state = $this->states->load($package->operationId);
        if ($state === null || $state->status !== 'backup_pending' || $state->id !== $package->operationId) {
            throw new BackupException('The operation is not ready for backup.');
        }
        $this->ensurePrivateRoot();
        $this->lock->acquire();
        $temporary = null;
        $state = $this->states->load($package->operationId) ?? $state;
        try {
            if ($state->status !== 'backup_pending') {
                throw new BackupException('The operation changed before backup started.');
            }
            $this->environmentPreflight->assertCompatible($package->manifest);
            $this->revalidatePackage($package);
            $this->disk->assertAvailable($this->backupRoot, max(64 * 1024 * 1024, $package->uncompressedBytes + $package->compressedBytes));
            $temporary = rtrim($this->backupRoot, '\\/').DIRECTORY_SEPARATOR.'.'.$package->operationId.'-'.bin2hex(random_bytes(8)).'.part';
            $this->createDirectory($temporary);
            $state = $state->withBackupPath($temporary);
            $this->states->save($state);
            $files = $this->snapshotFiles($package, $temporary);
            $databasePath = $temporary.DIRECTORY_SEPARATOR.'database.sql';
            $database = $this->database->create($pdo, $databasePath, $databaseName);
            $manifest = BackupManifest::fromArray([
                'format_version' => 1,
                'product_id' => $this->installed->productId(),
                'core_version' => $this->installed->version('core')->value,
                'schema_version' => $this->installed->version('schema')->value,
                'operation_id' => $package->operationId,
                'created_at' => gmdate(DATE_ATOM),
                'source_package' => [
                    'version' => $package->manifest->version()->value,
                    'file_count' => $package->fileCount,
                ],
                'files' => $files,
                'database' => array_merge($database, [
                    'file' => 'database.sql',
                    'database_id_hash' => hash('sha256', strtolower($databaseName)),
                ]),
                'protected_paths' => $this->protectedPaths->paths(),
            ]);
            $this->writeManifest($temporary, $manifest);
            $this->health->verify($temporary, $manifest);
            $final = rtrim($this->backupRoot, '\\/').DIRECTORY_SEPARATOR.$package->operationId;
            if (file_exists($final) || ! @rename($temporary, $final)) {
                throw new BackupException('The private backup could not be committed atomically.');
            }
            $temporary = null;
            $state = $state->withBackupPath($final)->withStatus('ready');
            $this->states->save($state);
            $this->audit->record('updater.backup_ready', ['operation_id' => $state->id, 'status' => 'ready', 'file_count' => count($files), 'table_count' => $database['table_count']]);

            return new BackupArtifact($package->operationId, $final, $manifest);
        } catch (Throwable $exception) {
            if ($temporary !== null) {
                $this->removeTree($temporary);
            }
            try {
                $failed = $state->withStatus('recovery_required', 'backup_incomplete');
                $this->states->save($failed);
                $this->audit->record('updater.backup_failed', ['operation_id' => $state->id, 'status' => 'recovery_required']);
            } catch (Throwable) {
                // Preserve the original failure without exposing internal details.
            }
            if ($exception instanceof BackupException) {
                throw $exception;
            }
            throw new BackupException('The backup operation failed.', 0, $exception);
        } finally {
            $this->lock->release();
        }
    }

    public function recoverInterrupted(string $operationId): OperationState
    {
        $state = $this->states->load($operationId);
        if ($state === null) {
            throw new BackupException('The updater operation does not exist.');
        }
        $this->lock->acquire();
        try {
            $state = $this->states->load($operationId) ?? $state;
            if (! in_array($state->status, ['backup_pending', 'recovery_required'], true)) {
                return $state;
            }
            if ($state->backupPath !== null && is_dir($state->backupPath)) {
                try {
                    $manifest = $this->health->verify($state->backupPath);
                    if ($manifest->operationId() === $operationId && basename($state->backupPath) === $operationId) {
                        $ready = $state->withStatus('ready');
                        $this->states->save($ready);

                        return $ready;
                    }
                } catch (Throwable) {
                    // Invalid or partial backups are removed below.
                }
                $this->removeTree($state->backupPath);
            }
            $recovered = $state->withStatus('recovery_required', 'backup_incomplete');
            $this->states->save($recovered);
            $this->audit->record('updater.backup_recovered', ['operation_id' => $operationId, 'status' => 'recovery_required']);

            return $recovered;
        } finally {
            $this->lock->release();
        }
    }

    private function revalidatePackage(VerifiedPackage $package): void
    {
        PathValidator::assertRegularFile($package->packagePath);
        DocumentRootResolver::assertOutside($this->projectRoot, $package->packagePath, $this->documentRoot);
        $operationDirectory = dirname($package->stagingPath);
        if (! PathValidator::within($operationDirectory, $package->packagePath)) {
            throw new BackupException('The verified package is outside its private staging directory.');
        }
        $temporary = rtrim($this->backupRoot, '\\/').DIRECTORY_SEPARATOR.'.package-recheck-'.bin2hex(random_bytes(8));
        try {
            $this->createDirectory($temporary);
            $inspection = $this->validator->validateAndExtract($package->packagePath, $temporary);
            if (! hash_equals($package->manifest->signedBytes(), $inspection->manifest->signedBytes()) || $inspection->manifest->version()->value !== $package->manifest->version()->value) {
                throw new BackupException('The package changed after verification.');
            }
        } finally {
            $this->removeTree($temporary);
        }
    }

    /** @return list<array{path:string,size:int,sha256:string,mode:int}> */
    private function snapshotFiles(VerifiedPackage $package, string $backupPath): array
    {
        $paths = [];
        foreach ($package->manifest->files() as $file) {
            $paths[$file['path']] = true;
        }
        foreach (self::FIXED_FILES as $path) {
            $paths[$path] = true;
        }
        foreach (self::PRESERVED_DIRECTORIES as $directory) {
            $source = rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory);
            if (is_dir($source) && ! is_link($source)) {
                $this->collectFiles($source, $this->projectRoot, $paths);
            }
        }
        $entries = [];
        foreach (array_keys($paths) as $relative) {
            $relative = PathValidator::relative($relative);
            $source = rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (! is_file($source)) {
                continue;
            }
            $this->copyFile($source, $backupPath.DIRECTORY_SEPARATOR.'files'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative));
            $entries[] = [
                'path' => $relative,
                'size' => (int) filesize($source),
                'sha256' => strtolower((string) hash_file('sha256', $source)),
                'mode' => ((int) fileperms($source)) & 0777,
            ];
        }
        usort($entries, static fn (array $left, array $right): int => strcmp($left['path'], $right['path']));

        return $entries;
    }

    /** @param array<string, bool> $paths */
    private function collectFiles(string $directory, string $root, array &$paths): void
    {
        PathValidator::assertNoSymlinkComponents($directory);
        foreach (new \DirectoryIterator($directory) as $entry) {
            if ($entry->isDot() || $entry->isLink()) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', substr($entry->getPathname(), strlen(rtrim($root, '\\/')))), '/');
            if ($entry->isDir()) {
                $this->collectFiles($entry->getPathname(), $root, $paths);
            } elseif ($entry->isFile()) {
                $paths[PathValidator::relative($relative)] = true;
            }
        }
    }

    private function copyFile(string $source, string $destination): void
    {
        PathValidator::assertRegularFile($source);
        PathValidator::assertNoSymlinkComponents($destination);
        $parent = dirname($destination);
        if (! is_dir($parent) && ! @mkdir($parent, 0700, true) && ! is_dir($parent)) {
            throw new BackupException('The file backup directory cannot be created.');
        }
        $input = @fopen($source, 'rb');
        $output = @fopen($destination, 'xb');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            throw new BackupException('A file could not be copied to the private backup.');
        }
        try {
            while (! feof($input)) {
                $chunk = fread($input, 8192);
                if ($chunk === false) {
                    throw new BackupException('A file backup read was interrupted.');
                }
                if ($chunk !== '' && fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new BackupException('A file backup write was interrupted.');
                }
            }
            fflush($output);
            @chmod($destination, 0600);
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    private function writeManifest(string $backupPath, BackupManifest $manifest): void
    {
        $temporary = $backupPath.DIRECTORY_SEPARATOR.'manifest.json.'.bin2hex(random_bytes(8)).'.tmp';
        if (@file_put_contents($temporary, $manifest->toJson(), LOCK_EX) === false || ! @rename($temporary, $backupPath.DIRECTORY_SEPARATOR.'manifest.json')) {
            @unlink($temporary);
            throw new BackupException('The backup manifest could not be committed.');
        }
        @chmod($backupPath.DIRECTORY_SEPARATOR.'manifest.json', 0600);
    }

    private function ensurePrivateRoot(): void
    {
        PathValidator::assertNoSymlinkComponents($this->backupRoot);
        if (! is_dir($this->backupRoot) && ! @mkdir($this->backupRoot, 0700, true) && ! is_dir($this->backupRoot)) {
            throw new BackupException('The private backup directory cannot be created.');
        }
        DocumentRootResolver::assertOutside($this->projectRoot, $this->backupRoot, $this->documentRoot);
        @chmod($this->backupRoot, 0700);
    }

    private function createDirectory(string $path): void
    {
        PathValidator::assertNoSymlinkComponents($path);
        if (! @mkdir($path, 0700, true) || ! is_dir($path)) {
            throw new BackupException('A private backup directory cannot be created.');
        }
    }

    private function removeTree(string $path): void
    {
        if (! is_dir($path) || is_link($path)) {
            return;
        }
        $root = realpath($this->backupRoot);
        $target = realpath($path);
        if ($root === false || $target === false || ! PathValidator::within($root, $target) || $target === $root) {
            throw new BackupException('The backup cleanup path is invalid.');
        }
        foreach (scandir($target) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $target.DIRECTORY_SEPARATOR.$entry;
            if (is_link($child)) {
                throw new BackupException('The backup cleanup encountered a symlink.');
            }
            if (is_dir($child)) {
                $this->removeTree($child);
            } elseif (! @unlink($child)) {
                throw new BackupException('The backup cleanup could not remove a file.');
            }
        }
        @rmdir($target);
    }
}
