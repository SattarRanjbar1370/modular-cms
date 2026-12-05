<?php

declare(strict_types=1);

namespace Updater\Backup;

use PDO;
use Throwable;
use Updater\Audit\AuditLogger;
use Updater\Database\PdoDatabaseBackup;
use Updater\Disk\DiskSpaceChecker;
use Updater\Maintenance\MaintenanceCoordinator;
use Updater\Maintenance\MaintenanceLease;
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
        private readonly ?MaintenanceCoordinator $maintenance = null,
    ) {}

    public function create(VerifiedPackage $package, PDO $pdo, string $databaseName, ?MaintenanceLease $existingMaintenance = null, bool $lockAlreadyHeld = false): BackupArtifact
    {
        $state = $this->states->load($package->operationId);
        if ($state === null || $state->status !== 'backup_pending' || $state->id !== $package->operationId) {
            throw new BackupException('The operation is not ready for backup.');
        }
        $this->ensurePrivateRoot();
        $ownsLock = ! $lockAlreadyHeld;
        if ($ownsLock) {
            $this->lock->acquire();
        }
        $temporary = null;
        $maintenanceLease = $existingMaintenance;
        $state = $this->states->load($package->operationId) ?? $state;
        try {
            if ($state->status !== 'backup_pending') {
                throw new BackupException('The operation changed before backup started.');
            }
            $this->environmentPreflight->assertCompatible($package->manifest);
            $this->revalidatePackage($package);
            if (! $maintenanceLease instanceof MaintenanceLease) {
                $maintenanceLease = ($this->maintenance ?? new MaintenanceCoordinator($this->backupRoot.DIRECTORY_SEPARATOR.'maintenance.lock'))->beginBackup($pdo, $databaseName, $package->operationId);
            }
            $fileEstimate = $this->estimateSnapshotBytes($package);
            $this->disk->assertAvailable($this->backupRoot, $this->database->estimateRequiredBytes($pdo, $databaseName, $fileEstimate));
            $temporary = rtrim($this->backupRoot, '\\/').DIRECTORY_SEPARATOR.'.'.$package->operationId.'-'.bin2hex(random_bytes(8)).'.part';
            $this->createDirectory($temporary);
            $state = $state->withBackupPath($temporary);
            $this->states->save($state);
            $snapshot = $this->snapshotFiles($package, $temporary);
            $files = $snapshot['files'];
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
                'removable_files' => $snapshot['removable_files'],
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
            if ($maintenanceLease instanceof MaintenanceLease && $existingMaintenance === null) {
                $maintenanceLease->release();
            }
            if ($ownsLock) {
                $this->lock->release();
            }
        }
    }

    public function refresh(VerifiedPackage $package, PDO $pdo, string $databaseName, ?MaintenanceLease $existingMaintenance = null, bool $lockAlreadyHeld = false): BackupArtifact
    {
        $state = $this->states->load($package->operationId);
        if ($state === null || $state->status !== 'ready' || $state->backupPath === null || $state->id !== $package->operationId) {
            throw new BackupException('The operation does not have a refreshable backup.');
        }
        $oldPath = $state->backupPath;
        if (basename(rtrim($oldPath, '\\/')) !== $package->operationId || ! PathValidator::within($this->backupRoot, $oldPath)) {
            throw new BackupException('The existing backup path is invalid.');
        }
        PathValidator::assertNoSymlinkComponents($oldPath);
        DocumentRootResolver::assertOutside($this->projectRoot, $oldPath, $this->documentRoot);
        try {
            $manifest = $this->health->verify($oldPath);
            if ($manifest->operationId() !== $package->operationId) {
                throw new BackupException('The existing backup belongs to another operation.');
            }
        } catch (BackupException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new BackupException('The existing backup could not be verified.', 0, $exception);
        }
        $this->states->save($state->withoutBackupPath()->withStatus('backup_pending', 'backup_refresh'));
        $this->removeTree($oldPath);

        return $this->create($package, $pdo, $databaseName, $existingMaintenance, $lockAlreadyHeld);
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

    public function revalidate(VerifiedPackage $package): void
    {
        $this->revalidatePackage($package);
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

    /** @return array{files:list<array{path:string,size:int,sha256:string,mode:int,root:string}>,removable_files:list<array{path:string,size:int,sha256:string,root:string}>} */
    private function snapshotFiles(VerifiedPackage $package, string $backupPath): array
    {
        $plan = $this->snapshotPlan($package);
        $entries = [];
        foreach ($plan['files'] as $item) {
            $prefix = $item['root'] === 'document_root' ? '__document_root__'.DIRECTORY_SEPARATOR : '';
            $destination = $backupPath.DIRECTORY_SEPARATOR.'files'.DIRECTORY_SEPARATOR.$prefix.str_replace('/', DIRECTORY_SEPARATOR, $item['path']);
            $metadata = $this->copyFile($item['source'], $destination);
            $entries[] = [
                'path' => $item['path'],
                'size' => $metadata['size'],
                'sha256' => $metadata['sha256'],
                'mode' => $metadata['mode'],
                'root' => $item['root'],
            ];
        }
        usort($entries, static fn (array $left, array $right): int => strcmp($left['root'].':'.$left['path'], $right['root'].':'.$right['path']));

        return ['files' => $entries, 'removable_files' => $plan['removable_files']];
    }

    private function estimateSnapshotBytes(VerifiedPackage $package): int
    {
        $plan = $this->snapshotPlan($package);
        $bytes = 0;
        foreach ($plan['files'] as $item) {
            $size = @filesize($item['source']);
            if ($size === false) {
                throw new BackupException('A file size could not be determined before backup.');
            }
            $bytes += (int) $size;
        }

        return $bytes + (1024 * 1024);
    }

    /** @return array{files:list<array{source:string,path:string,root:string}>,removable_files:list<array{path:string,size:int,sha256:string,root:string}>} */
    private function snapshotPlan(VerifiedPackage $package): array
    {
        $documentRoot = $this->documentRootForSnapshot();
        $files = [];
        $removable = [];
        foreach ($package->manifest->files() as $file) {
            $resolved = $this->resolveManagedPath($file['path'], $documentRoot);
            if ($resolved === null) {
                $removable[] = [
                    'path' => $this->documentRelative($file['path']) ?? PathValidator::relative($file['path']),
                    'size' => $file['size'],
                    'sha256' => $file['sha256'],
                    'root' => $this->documentRelative($file['path']) !== null ? 'document_root' : 'project',
                ];

                continue;
            }
            $this->addPlanFile($files, $resolved['source'], $resolved['path'], $resolved['root']);
        }
        foreach (self::FIXED_FILES as $path) {
            $resolved = $this->resolveManagedPath($path, $documentRoot);
            if ($resolved !== null) {
                $this->addPlanFile($files, $resolved['source'], $resolved['path'], $resolved['root']);
            }
        }
        foreach ($package->manifest->deprecatedFiles() as $path) {
            $resolved = $this->resolveManagedPath($path, $documentRoot);
            if ($resolved !== null) {
                $this->addPlanFile($files, $resolved['source'], $resolved['path'], $resolved['root']);
            }
        }
        foreach (self::PRESERVED_DIRECTORIES as $directory) {
            $source = rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory);
            if (is_dir($source) && ! is_link($source)) {
                $this->collectFiles($source, PathValidator::relative($directory), 'project', $files);
            }
        }
        if ($documentRoot !== null && ! PathValidator::within($this->projectRoot, $documentRoot)) {
            foreach (['storage', 'uploads', 'media'] as $directory) {
                $source = rtrim($documentRoot, '\\/').DIRECTORY_SEPARATOR.$directory;
                if (is_dir($source) && ! is_link($source)) {
                    $this->collectFiles($source, $directory, 'document_root', $files);
                }
            }
        }
        usort($removable, static fn (array $left, array $right): int => strcmp($left['root'].':'.$left['path'], $right['root'].':'.$right['path']));

        return ['files' => array_values($files), 'removable_files' => $removable];
    }

    /** @param array<string, array{source:string,path:string,root:string}> $files */
    private function collectFiles(string $directory, string $relativeDirectory, string $root, array &$files): void
    {
        PathValidator::assertNoSymlinkComponents($directory);
        foreach (new \DirectoryIterator($directory) as $entry) {
            if ($entry->isDot() || $entry->isLink()) {
                continue;
            }
            $relative = PathValidator::relative($relativeDirectory.'/'.$entry->getFilename());
            if ($entry->isDir()) {
                $this->collectFiles($entry->getPathname(), $relative, $root, $files);
            } elseif ($entry->isFile()) {
                $this->addPlanFile($files, $entry->getPathname(), $relative, $root);
            }
        }
    }

    /** @param array<string, array{source:string,path:string,root:string}> $files */
    private function addPlanFile(array &$files, string $source, string $relative, string $root): void
    {
        PathValidator::assertRegularFile($source);
        $relative = PathValidator::relative($relative);
        $files[$root.':'.PathValidator::key($relative)] = ['source' => $source, 'path' => $relative, 'root' => $root];
    }

    /** @return array{source:string,path:string,root:string}|null */
    private function resolveManagedPath(string $relative, string $documentRoot): ?array
    {
        $relative = PathValidator::relative($relative);
        $projectSource = rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (file_exists($projectSource)) {
            if (! is_file($projectSource)) {
                throw new BackupException('A managed backup path is not a regular file.');
            }

            return ['source' => $projectSource, 'path' => $relative, 'root' => 'project'];
        }
        $documentRelative = $this->documentRelative($relative);
        if ($documentRelative !== null) {
            $documentSource = rtrim($documentRoot, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $documentRelative);
            if (file_exists($documentSource)) {
                if (! is_file($documentSource)) {
                    throw new BackupException('A document-root backup path is not a regular file.');
                }

                return ['source' => $documentSource, 'path' => $documentRelative, 'root' => 'document_root'];
            }
        }

        return null;
    }

    private function documentRootForSnapshot(): string
    {
        try {
            return DocumentRootResolver::resolve($this->projectRoot, $this->documentRoot);
        } catch (Throwable $exception) {
            throw new BackupException('The real document root could not be determined for backup.', 0, $exception);
        }
    }

    private function documentRelative(string $relative): ?string
    {
        foreach (['public/', 'public_html/'] as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return PathValidator::relative(substr($relative, strlen($prefix)));
            }
        }

        return null;
    }

    /** @return array{size:int,sha256:string,mode:int} */
    private function copyFile(string $source, string $destination): array
    {
        PathValidator::assertRegularFile($source);
        $before = @stat($source);
        if (! is_array($before)) {
            throw new BackupException('A source file could not be inspected before backup.');
        }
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
            if (! fflush($output)) {
                throw new BackupException('A file backup could not be flushed.');
            }
            @chmod($destination, 0600);
        } finally {
            fclose($input);
            fclose($output);
        }
        $after = @stat($source);
        $size = @filesize($destination);
        $hash = @hash_file('sha256', $destination);
        $sourceHash = @hash_file('sha256', $source);
        if (! is_array($after) || (int) ($before['size'] ?? -1) !== (int) ($after['size'] ?? -2) || (int) ($before['mtime'] ?? -1) !== (int) ($after['mtime'] ?? -2) || $size === false || $hash === false || $sourceHash === false || ! hash_equals(strtolower($hash), strtolower($sourceHash))) {
            throw new BackupException('A source file changed during backup.');
        }

        return ['size' => (int) $size, 'sha256' => strtolower($hash), 'mode' => ((int) ($before['mode'] ?? 0600)) & 0777];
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
