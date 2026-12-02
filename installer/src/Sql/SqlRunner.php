<?php

declare(strict_types=1);

namespace Installer\Sql;

use Installer\Database\DatabaseConfig;
use Installer\Database\DatabaseLock;
use Installer\Database\DatabasePreflight;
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
    ) {}

    /** @param callable(array<string, mixed>):void|null $progress */
    public function run(PDO $pdo, DatabaseConfig $config, ?callable $progress = null): SqlRunResult
    {
        if ($this->marker->isInstalled()) {
            throw new SqlRunnerException('CMS_ALREADY_INSTALLED', 'The CMS installation marker is active.');
        }
        $versions = $this->catalog->versions();
        if (! $this->databaseLock->acquire($pdo, $config)) {
            throw new SqlRunnerException('SQL_LOCK_TIMEOUT', 'Another database operation is already running.');
        }
        try {
            if ($this->marker->isInstalled()) {
                throw new SqlRunnerException('CMS_ALREADY_INSTALLED', 'The CMS installation marker is active.');
            }
            $inspection = $this->preflight->inspect($pdo);
            if (! $inspection->canProceed) {
                throw new SqlRunnerException($inspection->errorCode ?? 'DB_NOT_READY', 'The database is not ready for schema execution.');
            }
            $this->history->ensure($pdo);
            $history = $this->history->rows($pdo);
            $results = [];
            $changed = false;

            foreach ($versions as $version) {
                $record = $history[$version->version] ?? null;
                if (is_array($record) && ((string) ($record['filename'] ?? '') !== $version->filename || ! hash_equals($version->checksum, (string) ($record['checksum'] ?? '')))) {
                    throw new SqlRunnerException('SQL_CHECKSUM_MISMATCH', 'A previously executed SQL file has changed.');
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
                    $this->history->markRecoveryRequired($pdo, $version->version, $exception->errorCode(), microtime(true) - $started);
                    $this->progress($progress, $version, 'recovery_required');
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

    private function skipIfAlreadyApplied(PDO $pdo, int $version, string $statement): bool
    {
        if (! in_array($version, [4, 5], true)) {
            return false;
        }
        if (preg_match('/\AALTER\s+TABLE\s+`?(posts|pages|modules)`?\s+ADD\s+COLUMN\s+`?([a-zA-Z0-9_]+)`?/i', trim($statement), $matches) !== 1) {
            return false;
        }

        return $this->columnExists($pdo, $matches[1], $matches[2]);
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
