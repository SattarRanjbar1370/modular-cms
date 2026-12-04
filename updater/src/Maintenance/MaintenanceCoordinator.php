<?php

declare(strict_types=1);

namespace Updater\Maintenance;

use PDO;
use Throwable;
use Updater\Path\PathValidator;

final class MaintenanceCoordinator
{
    public function __construct(private readonly string $lockPath) {}

    public function beginBackup(PDO $pdo, string $databaseName, string $operationId): MaintenanceLease
    {
        return $this->beginExclusive($pdo, $databaseName, $operationId);
    }

    public function beginRecovery(PDO $pdo, string $databaseName, string $operationId): MaintenanceLease
    {
        return $this->beginExclusive($pdo, $databaseName, $operationId);
    }

    private function beginExclusive(PDO $pdo, string $databaseName, string $operationId): MaintenanceLease
    {
        $handle = $this->open(LOCK_EX);
        $databaseLock = null;
        try {
            $databaseLock = $this->acquireDatabaseLock($pdo, $databaseName);
            $this->assertMarkerBelongsTo($operationId);
            $marker = $this->writeMarker($operationId);

            return new MaintenanceLease($handle, $pdo, $databaseLock, $marker);
        } catch (Throwable $exception) {
            if ($databaseLock !== null) {
                $this->releaseDatabaseLock($pdo, $databaseLock);
            }
            flock($handle, LOCK_UN);
            fclose($handle);
            throw $exception;
        }
    }

    public function beginWrite(?PDO $pdo = null, ?string $databaseName = null): MaintenanceLease
    {
        $marker = dirname($this->lockPath).DIRECTORY_SEPARATOR.'maintenance.json';
        if (is_link($marker) || is_file($marker)) {
            throw new MaintenanceException('Maintenance mode is active.');
        }
        $handle = $this->open(LOCK_SH);
        $databaseLock = null;
        try {
            if ($pdo instanceof PDO || $databaseName !== null) {
                if (! $pdo instanceof PDO || $databaseName === null) {
                    throw new MaintenanceException('A database connection and name are required together.');
                }
                $databaseLock = $this->acquireDatabaseLock($pdo, $databaseName);
            }

            return new MaintenanceLease($handle, $pdo, $databaseLock);
        } catch (Throwable $exception) {
            if ($databaseLock !== null && $pdo instanceof PDO) {
                $this->releaseDatabaseLock($pdo, $databaseLock);
            }
            flock($handle, LOCK_UN);
            fclose($handle);
            throw $exception;
        }
    }

    /** @template T */
    /** @param callable(): T $callback @return T */
    public function withWrite(callable $callback, ?PDO $pdo = null, ?string $databaseName = null): mixed
    {
        $lease = $this->beginWrite($pdo, $databaseName);
        try {
            return $callback();
        } finally {
            $lease->release();
        }
    }

    /** @return resource */
    private function open(int $lockType): mixed
    {
        PathValidator::assertNoSymlinkComponents($this->lockPath);
        $directory = dirname($this->lockPath);
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new MaintenanceException('The maintenance lock directory cannot be created.');
        }
        $handle = @fopen($this->lockPath, 'c+');
        if ($handle === false || ! flock($handle, $lockType | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new MaintenanceException('Maintenance mode is already active.');
        }
        @chmod($this->lockPath, 0600);

        return $handle;
    }

    private function acquireDatabaseLock(PDO $pdo, string $databaseName): string
    {
        if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'mysql' || preg_match('/\A[A-Za-z0-9_]+\z/', $databaseName) !== 1) {
            throw new MaintenanceException('A MySQL PDO connection and safe database name are required.');
        }
        $name = 'modular_cms_maintenance_'.substr(hash('sha256', strtolower($databaseName)), 0, 40);
        $statement = $pdo->prepare('SELECT GET_LOCK(:lock_name, 0)');
        $statement->execute(['lock_name' => $name]);
        if ((string) $statement->fetchColumn() !== '1') {
            throw new MaintenanceException('The database is busy with a write operation.');
        }

        return $name;
    }

    private function releaseDatabaseLock(PDO $pdo, string $databaseLock): void
    {
        try {
            $statement = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $statement->execute(['lock_name' => $databaseLock]);
        } catch (Throwable) {
            // Preserve the original operation error.
        }
    }

    private function writeMarker(string $operationId): string
    {
        if (preg_match('/\A[a-f0-9]{32}\z/', $operationId) !== 1) {
            throw new MaintenanceException('The maintenance operation identity is invalid.');
        }
        $marker = dirname($this->lockPath).DIRECTORY_SEPARATOR.'maintenance.json';
        PathValidator::assertNoSymlinkComponents($marker);
        if (is_link($marker) || (file_exists($marker) && ! is_file($marker))) {
            throw new MaintenanceException('The maintenance marker is not a regular file.');
        }
        $temporary = $marker.'.'.bin2hex(random_bytes(8)).'.tmp';
        $contents = json_encode(['operation_id' => $operationId, 'started_at' => gmdate(DATE_ATOM)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (@file_put_contents($temporary, $contents, LOCK_EX) === false) {
            @unlink($temporary);
            throw new MaintenanceException('The maintenance marker could not be written.');
        }
        if ((is_file($marker) && ! @unlink($marker)) || ! @rename($temporary, $marker)) {
            @unlink($temporary);
            throw new MaintenanceException('The maintenance marker could not be committed.');
        }
        @chmod($marker, 0600);

        return $marker;
    }

    private function assertMarkerBelongsTo(string $operationId): void
    {
        $marker = dirname($this->lockPath).DIRECTORY_SEPARATOR.'maintenance.json';
        if (! file_exists($marker)) {
            return;
        }
        if (is_link($marker) || ! is_file($marker)) {
            throw new MaintenanceException('The maintenance marker is not a regular file.');
        }
        try {
            $data = json_decode((string) file_get_contents($marker), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new MaintenanceException('The maintenance marker is invalid.', 0, $exception);
        }
        if (! is_array($data) || ! hash_equals($operationId, (string) ($data['operation_id'] ?? ''))) {
            throw new MaintenanceException('Another operation requires recovery before a new update can start.');
        }
    }
}
