<?php

declare(strict_types=1);

namespace Updater\Recovery;

use PDO;
use Throwable;
use Updater\Audit\AuditLogger;
use Updater\Backup\BackupHealthChecker;
use Updater\Backup\BackupManifest;
use Updater\Database\PdoDatabaseRestorer;
use Updater\Disk\DiskSpaceChecker;
use Updater\Disk\NativeDiskSpaceChecker;
use Updater\Maintenance\MaintenanceCoordinator;
use Updater\Maintenance\MaintenanceLease;
use Updater\Operation\OperationLock;
use Updater\Operation\OperationState;
use Updater\Operation\OperationStateStore;
use Updater\Path\DocumentRootResolver;
use Updater\Path\PathValidator;
use Updater\State\UpdateStateMachine;

final class RecoveryService
{
    public function __construct(
        private readonly OperationStateStore $states,
        private readonly OperationLock $lock,
        private readonly AuditLogger $audit,
        private readonly BackupHealthChecker $health,
        private readonly PdoDatabaseRestorer $database,
        private readonly FileRecovery $files,
        private readonly string $projectRoot,
        private readonly string $backupRoot,
        private readonly ?string $documentRoot = null,
        private readonly ?MaintenanceCoordinator $maintenance = null,
        private readonly ?DiskSpaceChecker $disk = null,
    ) {}

    public function restore(string $operationId, PDO $pdo, string $databaseName, ?MaintenanceLease $existingMaintenance = null, bool $lockAlreadyHeld = false): RecoveryResult
    {
        $state = $this->states->load($operationId);
        if ($state === null || ! in_array($state->status, ['ready', 'applying', 'health_check', 'recovery_required'], true) || $state->backupPath === null || $state->errorCode === 'backup_incomplete') {
            throw new RecoveryException('The operation is not ready for recovery.');
        }
        $this->assertBackupPath($state);
        $ownsLock = ! $lockAlreadyHeld;
        if ($ownsLock) {
            $this->lock->acquire();
        }
        $maintenanceLease = $existingMaintenance;
        $preserveMaintenance = false;
        try {
            $state = $this->states->load($operationId) ?? $state;
            if (! in_array($state->status, ['ready', 'applying', 'health_check', 'recovery_required'], true) || $state->backupPath === null || $state->errorCode === 'backup_incomplete') {
                throw new RecoveryException('The operation changed before recovery started.');
            }
            $this->assertBackupPath($state);
            try {
                $manifest = $this->health->verify($state->backupPath);
            } catch (Throwable $exception) {
                throw new RecoveryException('The backup could not be verified.', 0, $exception);
            }
            if ($manifest->operationId() !== $operationId) {
                throw new RecoveryException('The backup belongs to another operation.');
            }
            $database = $manifest->database();
            if (! hash_equals($database['database_id_hash'], hash('sha256', strtolower($databaseName)))) {
                throw new RecoveryException('The backup does not belong to the requested database.');
            }
            if (! $maintenanceLease instanceof MaintenanceLease) {
                $maintenanceLease = ($this->maintenance ?? new MaintenanceCoordinator($this->backupRoot.DIRECTORY_SEPARATOR.'maintenance.lock'))->beginRecovery($pdo, $databaseName, $operationId);
            }
            ($this->disk ?? new NativeDiskSpaceChecker)->assertAvailable($this->projectRoot, $this->requiredBytes($manifest));
            if ($state->status !== 'recovery_required' || $state->errorCode !== 'recovery_in_progress') {
                if ($state->status === 'ready') {
                    $machine = new UpdateStateMachine('ready');
                    $machine->transition('recovery_required');
                }
                $state = $state->withStatus('recovery_required', 'recovery_in_progress');
                $this->states->save($state);
            }
            try {
                $this->database->restore($pdo, $state->backupPath.DIRECTORY_SEPARATOR.'database.sql', $databaseName);
                $this->files->restore($manifest, $state->backupPath, $this->projectRoot, $this->documentRoot);
                $state = $state->withStatus('rolled_back');
                $this->states->save($state);
                $this->audit->record('updater.recovery_completed', ['operation_id' => $operationId, 'status' => 'rolled_back', 'file_count' => count($manifest->files())]);

                return new RecoveryResult($operationId, 'rolled_back', count($manifest->files()));
            } catch (Throwable $exception) {
                $preserveMaintenance = true;
                $failed = $state->withStatus('recovery_required', 'recovery_failed');
                $this->states->save($failed);
                $this->audit->record('updater.recovery_failed', ['operation_id' => $operationId, 'status' => 'recovery_required']);
                if ($exception instanceof RecoveryException) {
                    throw $exception;
                }
                throw new RecoveryException('The recovery operation failed.', 0, $exception);
            }
        } finally {
            if ($maintenanceLease instanceof MaintenanceLease && $existingMaintenance === null) {
                $maintenanceLease->release($preserveMaintenance);
            }
            if ($ownsLock) {
                $this->lock->release();
            }
        }
    }

    private function requiredBytes(BackupManifest $manifest): int
    {
        $bytes = $manifest->database()['size'];
        foreach ($manifest->files() as $file) {
            $bytes += $file['size'];
        }

        return max(64 * 1024 * 1024, $bytes + (1024 * 1024));
    }

    private function assertBackupPath(OperationState $state): void
    {
        $path = $state->backupPath;
        if ($path === null || basename(rtrim($path, '\\/')) !== $state->id || ! PathValidator::within($this->backupRoot, $path)) {
            throw new RecoveryException('The private backup path is invalid.');
        }
        PathValidator::assertNoSymlinkComponents($path);
        DocumentRootResolver::assertOutside($this->projectRoot, $path, $this->documentRoot);
    }
}
