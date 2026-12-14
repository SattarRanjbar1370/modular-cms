<?php

declare(strict_types=1);

namespace Installer\Sql;

use Installer\Database\DatabaseConfig;
use Installer\Database\DatabaseLock;
use Installer\Database\DatabasePreflight;
use Installer\Diagnostics\DiagnosticsGate;
use Installer\State\InstallationMarker;
use PDO;
use PDOException;

final class SqlRunner
{
    public function __construct(
        private readonly SqlVersionCatalog $catalog,
        private readonly DatabasePreflight $preflight,
        private readonly SqlHistoryStore $history,
        private readonly DatabaseLock $databaseLock,
        private readonly InstallationMarker $marker,
        private readonly DiagnosticsGate $diagnosticsGate,
    ) {}

    /** @param callable(array<string, mixed>):void|null $progress */
    public function run(PDO $pdo, DatabaseConfig $config, ?callable $progress = null, int $lockTimeout = 5, bool $allowInstalledMarker = false, ?SqlVersionCatalog $catalogOverride = null): SqlRunResult
    {
        if (! $allowInstalledMarker && $this->marker->isInstalled()) {
            throw new SqlRunnerException('CMS_ALREADY_INSTALLED', 'The CMS installation marker is active.');
        }
        $this->diagnosticsGate->assertReady();
        $versions = ($catalogOverride ?? $this->catalog)->versions();
        if (! $this->databaseLock->acquire($pdo, $config, $lockTimeout)) {
            throw new SqlRunnerException('SQL_LOCK_TIMEOUT', 'Another database operation is already running.');
        }
        try {
            if (! $allowInstalledMarker && $this->marker->isInstalled()) {
                throw new SqlRunnerException('CMS_ALREADY_INSTALLED', 'The CMS installation marker is active.');
            }
            $inspection = $this->preflight->inspect($pdo);
            if (! $inspection->canProceed) {
                throw new SqlRunnerException($inspection->errorCode ?? 'DB_NOT_READY', 'The database is not ready for schema execution.');
            }
            $this->history->ensure($pdo);
            $history = $this->history->rows($pdo);
            $this->validateHistory($history, $versions);
            $results = [];
            $changed = false;

            foreach ($versions as $version) {
                $record = $history[$version->version] ?? null;
                if (is_array($record) && ((string) ($record['filename'] ?? '') !== $version->filename || ! hash_equals($version->checksum, (string) ($record['checksum'] ?? '')))) {
                    throw new SqlRunnerException('SQL_CHECKSUM_MISMATCH', 'A previously executed SQL file has changed.');
                }
                if (is_array($record) && ($record['status'] ?? '') === 'running') {
                    $this->history->markRecoveryRequired($pdo, $version->version, 'INTERRUPTED_RUN', 0.0);
                    $record['status'] = 'recovery_required';
                    $history[$version->version] = $record;
                }
                if (is_array($record) && ($record['status'] ?? '') === 'applied') {
                    if ($this->preflight->missingForVersion($pdo, $version->version) !== []) {
                        throw new SqlRunnerException('SQL_APPLIED_SCHEMA_MISMATCH', 'An applied SQL version no longer matches the database structure.');
                    }
                    $results[] = ['version' => $version->version, 'filename' => $version->filename, 'status' => 'applied'];

                    continue;
                }
                if (! is_array($record)) {
                    $this->history->insertPending($pdo, $version);
                }
                $this->history->markRunning($pdo, $version->version);
                $this->progress($progress, $version, 'running');
                $started = microtime(true);
                try {
                    $this->applyVersion($pdo, $version);
                    $missing = $this->preflight->missingForVersion($pdo, $version->version);
                    if ($missing !== []) {
                        throw new SqlRunnerException('SQL_POSTCONDITION_FAILED', 'The SQL version did not produce the required structure.');
                    }
                    $duration = microtime(true) - $started;
                    $this->history->markApplied($pdo, $version->version, $duration);
                    $results[] = ['version' => $version->version, 'filename' => $version->filename, 'status' => 'applied', 'duration' => round($duration, 6)];
                    $changed = true;
                    $this->progress($progress, $version, 'applied');
                } catch (SqlRunnerException $exception) {
                    if ($exception->errorCode() === 'SQL_READ_FAILED') {
                        $this->history->markFailed($pdo, $version->version, $exception->errorCode(), microtime(true) - $started);
                        $this->progress($progress, $version, 'failed');
                    } else {
                        $this->history->markRecoveryRequired($pdo, $version->version, $exception->errorCode(), microtime(true) - $started);
                        $this->progress($progress, $version, 'recovery_required');
                    }
                    throw $exception;
                } catch (PDOException) {
                    $errorCode = 'SQL_EXECUTION_FAILED';
                    $this->history->markRecoveryRequired($pdo, $version->version, $errorCode, microtime(true) - $started);
                    $this->progress($progress, $version, 'recovery_required');
                    throw new SqlRunnerException($errorCode, 'A SQL version could not be executed safely.');
                }
            }

            return new SqlRunResult($changed ? 'applied' : 'already_applied', $results);
        } finally {
            $this->databaseLock->release($pdo);
        }
    }

    private function applyVersion(PDO $pdo, SqlVersion $version): void
    {
        $sql = file_get_contents($version->path);
        if ($sql === false) {
            throw new SqlRunnerException('SQL_READ_FAILED', 'A trusted SQL file could not be read.');
        }
        foreach (SqlScriptParser::split($sql) as $statement) {
            if ($this->skipIfAlreadyApplied($pdo, $version->version, $statement)) {
                continue;
            }
            $pdo->exec($statement);
        }
    }

    /** @param array<int, array<string, mixed>> $history */
    /** @param list<SqlVersion> $versions */
    private function validateHistory(array $history, array $versions): void
    {
        $catalog = [];
        foreach ($versions as $version) {
            $catalog[$version->version] = $version;
        }
        foreach ($history as $historyVersion => $record) {
            if (! isset($catalog[$historyVersion])) {
                throw new SqlRunnerException('SQL_HISTORY_UNKNOWN_VERSION', 'The SQL history contains an unknown version.');
            }
            $status = (string) ($record['status'] ?? '');
            if (! in_array($status, SqlHistoryStore::STATUSES, true)) {
                throw new SqlRunnerException('SQL_HISTORY_INVALID_STATUS', 'The SQL history contains an invalid status.');
            }
            if ((string) ($record['filename'] ?? '') !== $catalog[$historyVersion]->filename || ! hash_equals($catalog[$historyVersion]->checksum, (string) ($record['checksum'] ?? ''))) {
                throw new SqlRunnerException('SQL_CHECKSUM_MISMATCH', 'A previously executed SQL file has changed.');
            }
            if ($status !== 'pending' && ($record['started_at'] ?? null) === null) {
                throw new SqlRunnerException('SQL_HISTORY_INVALID_STATE', 'The SQL history contains a record without a start time.');
            }
            if (in_array($status, ['applied', 'failed', 'recovery_required'], true) && ($record['completed_at'] ?? null) === null) {
                throw new SqlRunnerException('SQL_HISTORY_INVALID_STATE', 'The SQL history contains an incomplete terminal record.');
            }
            if ($status === 'running' && ($record['completed_at'] ?? null) !== null) {
                throw new SqlRunnerException('SQL_HISTORY_INVALID_STATE', 'The SQL history contains a running record with a completion time.');
            }
        }

        $gap = false;
        foreach ($versions as $version) {
            $record = $history[$version->version] ?? null;
            if (! is_array($record) || ($record['status'] ?? '') !== 'applied') {
                $gap = true;

                continue;
            }
            if ($gap) {
                throw new SqlRunnerException('SQL_HISTORY_OUT_OF_ORDER', 'The SQL history contains an applied version after an incomplete version.');
            }
        }
    }

    private function skipIfAlreadyApplied(PDO $pdo, int $version, string $statement): bool
    {
        $statement = trim($statement);
        if ($version === 6 && preg_match('/\ACREATE\s+TABLE\s+`?content_slug_redirects`?\s*\(/i', $statement) === 1) {
            return $this->tableExists($pdo, 'content_slug_redirects')
                && $this->preflight->missingForVersion($pdo, 6) === [];
        }
        if ($version === 9 && preg_match('/\AALTER\s+TABLE\s+`?media_assets`?\s+ADD\s+(?:INDEX|KEY)\s+`?media_checksum_index`?/i', $statement) === 1) {
            return $this->preflight->missingForVersion($pdo, 9) === [];
        }
        if (! in_array($version, [4, 5, 6], true)) {
            return false;
        }
        if (preg_match('/\AALTER\s+TABLE\s+`?(posts|pages|modules|categories|tags)`?\s+ADD\s+COLUMN\s+`?([a-zA-Z0-9_]+)`?/i', $statement, $matches) !== 1) {
            return false;
        }

        return $this->columnExists($pdo, $matches[1], $matches[2]);
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name');
        $statement->execute(['table_name' => $table]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name');
        $statement->execute(['table_name' => $table, 'column_name' => $column]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function progress(?callable $progress, SqlVersion $version, string $status): void
    {
        if ($progress !== null) {
            $progress(['version' => $version->version, 'filename' => $version->filename, 'status' => $status]);
        }
    }
}
