<?php

declare(strict_types=1);

namespace Installer\Sql;

use PDO;
use PDOException;

final class SqlHistoryStore
{
    public const TABLE = 'cms_schema_versions';

    /** @var list<string> */
    public const STATUSES = ['pending', 'running', 'applied', 'failed', 'recovery_required'];

    public function ensure(PDO $pdo): void
    {
        try {
            $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS `cms_schema_versions` (
    `version` INT UNSIGNED NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `checksum` CHAR(64) NOT NULL,
    `status` VARCHAR(30) NOT NULL,
    `started_at` DATETIME(6) NULL,
    `completed_at` DATETIME(6) NULL,
    `execution_duration` DECIMAL(14,6) NULL,
    `error_code` VARCHAR(100) NULL,
    PRIMARY KEY (`version`),
    KEY `cms_schema_versions_status_index` (`status`),
    CONSTRAINT `cms_schema_versions_status_check` CHECK (`status` IN ('pending', 'running', 'applied', 'failed', 'recovery_required'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        } catch (PDOException) {
            throw new SqlRunnerException('HISTORY_TABLE_FAILED', 'The SQL history table could not be prepared.');
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function rows(PDO $pdo): array
    {
        try {
            $statement = $pdo->query('SELECT version, filename, checksum, status, started_at, completed_at, execution_duration, error_code FROM `cms_schema_versions` ORDER BY version');
            $rows = [];
            foreach ($statement->fetchAll() as $row) {
                $rows[(int) $row['version']] = $row;
            }

            return $rows;
        } catch (PDOException) {
            throw new SqlRunnerException('HISTORY_READ_FAILED', 'The SQL history could not be read.');
        }
    }

    public function insertPending(PDO $pdo, SqlVersion $version): void
    {
        try {
            $statement = $pdo->prepare('INSERT INTO `cms_schema_versions` (`version`, `filename`, `checksum`, `status`) VALUES (:version, :filename, :checksum, \'pending\') ON DUPLICATE KEY UPDATE `version` = `version`');
            $statement->execute(['version' => $version->version, 'filename' => $version->filename, 'checksum' => $version->checksum]);
        } catch (PDOException) {
            throw new SqlRunnerException('HISTORY_WRITE_FAILED', 'The SQL history could not be updated.');
        }
    }

    public function markRunning(PDO $pdo, int $version): void
    {
        $this->update($pdo, $version, "`status` = 'running', `started_at` = UTC_TIMESTAMP(6), `completed_at` = NULL, `execution_duration` = NULL, `error_code` = NULL");
    }

    public function markApplied(PDO $pdo, int $version, float $duration): void
    {
        $this->update($pdo, $version, "`status` = 'applied', `completed_at` = UTC_TIMESTAMP(6), `execution_duration` = :duration, `error_code` = NULL", ['duration' => $duration]);
    }

    public function markRecoveryRequired(PDO $pdo, int $version, string $errorCode, float $duration): void
    {
        $this->update($pdo, $version, "`status` = 'recovery_required', `completed_at` = UTC_TIMESTAMP(6), `execution_duration` = :duration, `error_code` = :error_code", ['duration' => $duration, 'error_code' => $errorCode]);
    }

    public function markFailed(PDO $pdo, int $version, string $errorCode, float $duration): void
    {
        $this->update($pdo, $version, "`status` = 'failed', `completed_at` = UTC_TIMESTAMP(6), `execution_duration` = :duration, `error_code` = :error_code", ['duration' => $duration, 'error_code' => $errorCode]);
    }

    /** @param array<string, scalar> $parameters */
    private function update(PDO $pdo, int $version, string $set, array $parameters = []): void
    {
        try {
            $statement = $pdo->prepare('UPDATE `cms_schema_versions` SET '.$set.' WHERE `version` = :version');
            $parameters['version'] = $version;
            $statement->execute($parameters);
        } catch (PDOException) {
            throw new SqlRunnerException('HISTORY_WRITE_FAILED', 'The SQL history could not be updated.');
        }
    }
}
