<?php

declare(strict_types=1);

namespace Updater\Apply;

use PDO;
use Throwable;
use Updater\Audit\AuditLogger;
use Updater\Backup\BackupArtifact;
use Updater\Backup\BackupHealthChecker;
use Updater\Backup\BackupService;
use Updater\Maintenance\MaintenanceCoordinator;
use Updater\Maintenance\MaintenanceLease;
use Updater\Operation\OperationLock;
use Updater\Operation\OperationState;
use Updater\Operation\OperationStateStore;
use Updater\Package\VerifiedPackage;
use Updater\Path\PathValidator;
use Updater\Recovery\RecoveryService;

final class UpdateApplyService
{
    public function __construct(
        private readonly OperationStateStore $states,
        private readonly OperationLock $lock,
        private readonly AuditLogger $audit,
        private readonly MaintenanceCoordinator $maintenance,
        private readonly BackupService $backup,
        private readonly RecoveryService $recovery,
        private readonly BackupHealthChecker $backupHealth,
        private readonly UpdateEnvironmentPreflight $preflight,
        private readonly UpdateFileApplier $files,
        private readonly SchemaUpdateRunner $schema,
        private readonly UpdateHealthChecker $health,
    ) {}

    public function apply(VerifiedPackage $package, PDO $pdo, string $databaseName): UpdateApplyResult
    {
        $state = $this->states->load($package->operationId);
        if ($state === null || ! in_array($state->status, ['backup_pending', 'ready'], true) || $state->id !== $package->operationId) {
            throw new UpdateApplyException('The update operation is not ready to apply.');
        }
        $this->assertPackageMatchesState($state, $package);
        $this->lock->acquire();
        $maintenance = null;
        $artifact = null;
        $preserveMaintenance = false;
        try {
            $state = $this->states->load($package->operationId) ?? $state;
            if (! in_array($state->status, ['backup_pending', 'ready'], true)) {
                throw new UpdateApplyException('The update operation changed before apply started.');
            }
            $this->assertPackageMatchesState($state, $package);
            $this->preflight->assertReady($pdo, $databaseName, $package->manifest);
            $this->backup->revalidate($package);
            $maintenance = $this->maintenance->beginBackup($pdo, $databaseName, $package->operationId);
            if ($state->status === 'backup_pending') {
                $artifact = $this->backup->create($package, $pdo, $databaseName, $maintenance, true);
            } else {
                if ($state->backupPath === null) {
                    throw new UpdateApplyException('A ready operation has no verified backup.');
                }
                $manifest = $this->backupHealth->verify($state->backupPath);
                if ($manifest->operationId() !== $package->operationId) {
                    throw new UpdateApplyException('The existing backup belongs to another operation.');
                }
                $artifact = new BackupArtifact($package->operationId, $state->backupPath, $manifest);
            }
            $state = $this->states->load($package->operationId) ?? $state;
            $state = $state->withStatus('applying');
            $this->states->save($state);
            $this->files->apply($package);
            $this->schema->run($pdo, $package);
            $state = $state->withStatus('health_check');
            $this->states->save($state);
            $this->health->assertHealthy($pdo, $databaseName, $package);
            $state = $state->withStatus('completed');
            $this->states->save($state);
            $this->audit->record('updater.apply_completed', ['operation_id' => $package->operationId, 'status' => 'completed', 'version' => $package->manifest->version()->value]);

            return new UpdateApplyResult($package->operationId, 'completed');
        } catch (Throwable $exception) {
            $state = $this->states->load($package->operationId) ?? $state;
            if ($artifact instanceof BackupArtifact && $state->backupPath !== null && $state->errorCode !== 'backup_incomplete') {
                try {
                    $state = $state->withStatus('recovery_required', 'apply_failed');
                    $this->states->save($state);
                    $recovery = $this->recovery->restore($package->operationId, $pdo, $databaseName, $maintenance, true);
                    $this->audit->record('updater.apply_rolled_back', ['operation_id' => $package->operationId, 'status' => $recovery->status]);

                    return new UpdateApplyResult($package->operationId, 'rolled_back', true, 'apply_failed');
                } catch (Throwable $recoveryException) {
                    $preserveMaintenance = true;
                    try {
                        $this->states->save(($this->states->load($package->operationId) ?? $state)->withStatus('recovery_required', 'recovery_failed'));
                        $this->audit->record('updater.apply_recovery_failed', ['operation_id' => $package->operationId, 'status' => 'recovery_required']);
                    } catch (Throwable) {
                        // Preserve the original operation failure and maintenance marker.
                    }
                    throw new UpdateApplyException('The update failed and requires recovery.', 0, $recoveryException);
                }
            }
            if ($state->status === 'backup_pending') {
                $this->states->save($state->withStatus('failed', 'apply_preflight_failed'));
            }
            if ($exception instanceof UpdateApplyException) {
                throw $exception;
            }
            throw new UpdateApplyException('The update operation failed.', 0, $exception);
        } finally {
            if ($maintenance instanceof MaintenanceLease) {
                $maintenance->release($preserveMaintenance);
            }
            $this->lock->release();
        }
    }

    public function recoverInterrupted(string $operationId, PDO $pdo, string $databaseName): UpdateApplyResult
    {
        $state = $this->states->load($operationId);
        if ($state === null || ! in_array($state->status, ['applying', 'health_check', 'recovery_required'], true) || $state->backupPath === null) {
            throw new UpdateApplyException('The operation has no recoverable update state.');
        }
        $this->lock->acquire();
        $maintenance = null;
        $preserveMaintenance = false;
        try {
            $maintenance = $this->maintenance->beginRecovery($pdo, $databaseName, $operationId);
            $result = $this->recovery->restore($operationId, $pdo, $databaseName, $maintenance, true);
            $this->audit->record('updater.apply_interrupted_recovered', ['operation_id' => $operationId, 'status' => $result->status]);

            return new UpdateApplyResult($operationId, $result->status, true, 'interrupted_operation');
        } catch (Throwable $exception) {
            $preserveMaintenance = true;
            throw $exception instanceof UpdateApplyException ? $exception : new UpdateApplyException('The interrupted update requires recovery.', 0, $exception);
        } finally {
            if ($maintenance instanceof MaintenanceLease) {
                $maintenance->release($preserveMaintenance);
            }
            $this->lock->release();
        }
    }

    private function assertPackageMatchesState(OperationState $state, VerifiedPackage $package): void
    {
        if ($state->packagePath === null || ! PathValidator::within($state->stagingPath, $package->packagePath) || ! PathValidator::within($state->stagingPath, $package->stagingPath) || ! hash_equals(strtolower($state->packagePath), strtolower($package->packagePath))) {
            throw new UpdateApplyException('The verified package does not match the persisted operation.');
        }
    }
}
