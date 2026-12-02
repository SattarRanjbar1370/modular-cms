<?php

declare(strict_types=1);

namespace Installer\Database;

use PDO;
use PDOException;

final class DatabasePreflight
{
    public function inspect(PDO $pdo, bool $installedMarker = false): DatabaseInspectionResult
    {
        try {
            $server = $pdo->query('SELECT VERSION() AS version, @@version_comment AS version_comment, @@character_set_database AS charset_name, @@collation_database AS collation_name')->fetch();
            if (! is_array($server)) {
                throw new DatabasePreflightException('DB_SERVER_INFO_FAILED', 'Database server information is unavailable.');
            }

            $version = (string) ($server['version'] ?? '');
            $serverType = stripos((string) ($server['version_comment'] ?? ''), 'mariadb') !== false ? 'mariadb' : 'mysql';
            $charset = (string) ($server['charset_name'] ?? '');
            $collation = (string) ($server['collation_name'] ?? '');
            $missingPermissions = $this->missingPermissions($pdo);
            $tables = $this->tables($pdo);
            $columns = $this->columns($pdo);
            $history = in_array('cms_schema_versions', $tables, true) ? $this->history($pdo) : [];
            $foreignTables = array_values(array_diff($tables, array_merge(SchemaContract::allTables(), ['cms_schema_versions'])));
            $missingStructure = SchemaContract::missingForExistingTables($tables, $columns);
            $compatible = $this->compatibleServer($version, $serverType) && $charset === 'utf8mb4' && str_starts_with($collation, 'utf8mb4_');
            $status = $this->classify($tables, $history, $foreignTables, $missingStructure, $installedMarker);
            $canProceed = $compatible && $missingPermissions === [] && in_array($status, ['empty', 'cms_partial', 'cms_initialized'], true);
            $message = $this->message($status, $canProceed, $missingPermissions, $foreignTables, $missingStructure, $compatible);

            return new DatabaseInspectionResult(
                $status,
                $canProceed,
                'mysql',
                $version,
                $serverType,
                $charset,
                $collation,
                count($tables),
                $missingPermissions,
                $foreignTables,
                $missingStructure,
                $history,
                $message,
                $canProceed ? null : $this->errorCode($status, $compatible, $missingPermissions, $foreignTables, $missingStructure),
            );
        } catch (InstallerDatabaseException $exception) {
            throw $exception;
        } catch (PDOException) {
            throw new DatabasePreflightException('DB_PREFLIGHT_FAILED', 'Database preflight failed.');
        }
    }

    /** @return list<string> */
    public function missingForVersion(PDO $pdo, int $version): array
    {
        try {
            return SchemaContract::missingForVersion($version, $this->tables($pdo), $this->columns($pdo));
        } catch (PDOException) {
            throw new DatabasePreflightException('DB_SCHEMA_READ_FAILED', 'Database schema could not be inspected.');
        }
    }

    /** @return list<string> */
    private function tables(PDO $pdo): array
    {
        $statement = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME");

        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** @return array<string, list<string>> */
    private function columns(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION');
        $columns = [];
        foreach ($statement->fetchAll() as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? '');
            $column = (string) ($row['COLUMN_NAME'] ?? '');
            if ($table !== '' && $column !== '') {
                $columns[$table][] = $column;
            }
        }

        return $columns;
    }

    /** @return list<array<string, mixed>> */
    private function history(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT version, filename, checksum, status, started_at, completed_at, execution_duration, error_code FROM `cms_schema_versions` ORDER BY version');

        return array_map(static function (array $row): array {
            return [
                'version' => (int) ($row['version'] ?? 0),
                'filename' => (string) ($row['filename'] ?? ''),
                'checksum' => (string) ($row['checksum'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'started_at' => $row['started_at'],
                'completed_at' => $row['completed_at'],
                'execution_duration' => $row['execution_duration'],
                'error_code' => $row['error_code'],
            ];
        }, $statement->fetchAll());
    }

    /** @return list<string> */
    private function missingPermissions(PDO $pdo): array
    {
        $statement = $pdo->query('SHOW GRANTS FOR CURRENT_USER()');
        $grants = array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
        $database = strtolower((string) $pdo->query('SELECT DATABASE()')->fetchColumn());
        $effective = [];
        foreach ($grants as $grant) {
            $grant = strtoupper($grant);
            if (preg_match('/\AGRANT\s+(.+?)\s+ON\s+(.+?)\s+TO\s+/i', $grant, $matches) !== 1) {
                continue;
            }
            $scope = strtolower(str_replace('`', '', trim($matches[2])));
            if ($scope !== '*.*' && $scope !== $database.'.*') {
                continue;
            }
            $privileges = array_map('trim', explode(',', strtoupper($matches[1])));
            if (in_array('ALL PRIVILEGES', $privileges, true)) {
                return [];
            }
            foreach ($privileges as $privilege) {
                $effective[$privilege] = true;
            }
        }
        $required = ['SELECT', 'INSERT', 'UPDATE', 'CREATE', 'ALTER', 'INDEX', 'REFERENCES'];

        return array_values(array_filter($required, static fn (string $permission): bool => ! isset($effective[$permission])));
    }

    private function compatibleServer(string $version, string $serverType): bool
    {
        return $serverType === 'mariadb'
            ? version_compare($version, '10.4.0', '>=')
            : version_compare($version, '8.0.0', '>=');
    }

    /** @param list<array<string, mixed>> $history */
    /** @param list<string> $foreignTables */
    /** @param list<string> $missingStructure */
    private function classify(array $tables, array $history, array $foreignTables, array $missingStructure, bool $installedMarker): string
    {
        if ($installedMarker) {
            return 'cms_installed';
        }
        if ($tables === []) {
            return 'empty';
        }
        $knownTables = array_values(array_intersect($tables, array_merge(SchemaContract::allTables(), ['cms_schema_versions'])));
        if ($knownTables === []) {
            return 'foreign_database';
        }
        if ($foreignTables !== []) {
            return 'unknown';
        }
        if ($missingStructure !== []) {
            return 'incompatible';
        }
        $requiredTables = SchemaContract::allTables();
        $hasAllTables = array_diff($requiredTables, $tables) === [];
        $hasAllHistory = count($history) === count(SchemaContract::versions()) && count(array_filter($history, static fn (array $row): bool => ($row['status'] ?? '') === 'applied')) === count(SchemaContract::versions());

        return $hasAllTables && $hasAllHistory ? 'cms_initialized' : 'cms_partial';
    }

    /** @param list<string> $missingPermissions */
    /** @param list<string> $foreignTables */
    /** @param list<string> $missingStructure */
    private function message(string $status, bool $canProceed, array $missingPermissions, array $foreignTables, array $missingStructure, bool $compatible): string
    {
        if (! $compatible) {
            return 'Database server, charset or collation is incompatible.';
        }
        if ($missingPermissions !== []) {
            return 'The database user lacks required privileges.';
        }
        if ($foreignTables !== []) {
            return 'The database contains unrelated tables and cannot be used safely.';
        }
        if ($missingStructure !== []) {
            return 'Existing CMS tables do not match the required structure.';
        }
        if ($status === 'cms_installed') {
            return 'The CMS installation marker is active.';
        }
        if ($status === 'cms_initialized') {
            return 'The CMS schema is already initialized.';
        }
        if ($canProceed) {
            return $status === 'empty' ? 'The database is empty and ready for a fresh schema.' : 'The database contains a recoverable CMS partial state.';
        }

        return 'The database cannot be used safely.';
    }

    /** @param list<string> $missingPermissions */
    /** @param list<string> $foreignTables */
    /** @param list<string> $missingStructure */
    private function errorCode(string $status, bool $compatible, array $missingPermissions, array $foreignTables, array $missingStructure): string
    {
        if (! $compatible) {
            return 'DB_INCOMPATIBLE';
        }
        if ($missingPermissions !== []) {
            return 'DB_PRIVILEGES_INSUFFICIENT';
        }
        if ($foreignTables !== []) {
            return 'DB_FOREIGN_TABLES';
        }
        if ($missingStructure !== []) {
            return 'DB_SCHEMA_INCOMPATIBLE';
        }

        return match ($status) {
            'cms_installed' => 'CMS_ALREADY_INSTALLED',
            'unknown' => 'DB_STATUS_UNKNOWN',
            default => 'DB_NOT_READY',
        };
    }
}
