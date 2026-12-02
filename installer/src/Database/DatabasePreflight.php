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
            $indexes = $this->indexes($pdo);
            $foreignKeys = $this->foreignKeys($pdo);
            $checks = $this->checks($pdo);
            $tableMetadata = $this->tableMetadata($pdo);
            $history = in_array('cms_schema_versions', $tables, true) ? $this->history($pdo) : [];
            $foreignTables = array_values(array_diff($tables, array_merge(SchemaContract::allTables(), ['cms_schema_versions'])));
            $missingStructure = SchemaContract::missingForExistingTables($tables, $columns, $indexes, $foreignKeys, $checks, $tableMetadata);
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
            return SchemaContract::missingForVersion($version, $this->tables($pdo), $this->columns($pdo), $this->indexes($pdo), $this->foreignKeys($pdo), $this->checks($pdo), $this->tableMetadata($pdo));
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

    /** @return array<string, array<string, array{type:string,nullable:string,default:mixed,extra:string}>> */
    private function columns(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION');
        $columns = [];
        foreach ($statement->fetchAll() as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? '');
            $column = (string) ($row['COLUMN_NAME'] ?? '');
            if ($table !== '' && $column !== '') {
                $columns[$table][$column] = [
                    'type' => strtolower((string) ($row['COLUMN_TYPE'] ?? '')),
                    'nullable' => strtoupper((string) ($row['IS_NULLABLE'] ?? '')),
                    'default' => $row['COLUMN_DEFAULT'] ?? null,
                    'extra' => strtoupper((string) ($row['EXTRA'] ?? '')),
                ];
            }
        }

        return $columns;
    }

    /** @return array<string, array<string, array{unique:bool,columns:list<string>}>> */
    private function indexes(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IS NOT NULL ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX');
        $indexes = [];
        foreach ($statement->fetchAll() as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? '');
            $name = (string) ($row['INDEX_NAME'] ?? '');
            $column = (string) ($row['COLUMN_NAME'] ?? '');
            if ($table === '' || $name === '' || $column === '') {
                continue;
            }
            $indexes[$table][$name] ??= ['unique' => (int) ($row['NON_UNIQUE'] ?? 1) === 0, 'columns' => []];
            $indexes[$table][$name]['columns'][(int) ($row['SEQ_IN_INDEX'] ?? 0)] = $column;
        }
        foreach ($indexes as &$tableIndexes) {
            foreach ($tableIndexes as &$index) {
                ksort($index['columns']);
                $index['columns'] = array_values($index['columns']);
            }
        }

        return $indexes;
    }

    /** @return array<string, array<string, array{columns:list<string>,referenced_table:string,referenced_columns:list<string>,on_delete:string}>> */
    private function foreignKeys(PDO $pdo): array
    {
        $statement = $pdo->query("SELECT kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.COLUMN_NAME, kcu.ORDINAL_POSITION, kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME, COALESCE(rc.DELETE_RULE, 'RESTRICT') AS DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE kcu LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS rc ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME AND rc.TABLE_NAME = kcu.TABLE_NAME WHERE kcu.TABLE_SCHEMA = DATABASE() AND kcu.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION");
        $foreignKeys = [];
        foreach ($statement->fetchAll() as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? '');
            $name = (string) ($row['CONSTRAINT_NAME'] ?? '');
            if ($table === '' || $name === '') {
                continue;
            }
            $foreignKeys[$table][$name] ??= [
                'columns' => [],
                'referenced_table' => (string) ($row['REFERENCED_TABLE_NAME'] ?? ''),
                'referenced_columns' => [],
                'on_delete' => strtoupper((string) ($row['DELETE_RULE'] ?? 'RESTRICT')),
            ];
            $position = (int) ($row['ORDINAL_POSITION'] ?? 0);
            $foreignKeys[$table][$name]['columns'][$position] = (string) ($row['COLUMN_NAME'] ?? '');
            $foreignKeys[$table][$name]['referenced_columns'][$position] = (string) ($row['REFERENCED_COLUMN_NAME'] ?? '');
        }
        foreach ($foreignKeys as &$tableKeys) {
            foreach ($tableKeys as &$foreignKey) {
                ksort($foreignKey['columns']);
                ksort($foreignKey['referenced_columns']);
                $foreignKey['columns'] = array_values($foreignKey['columns']);
                $foreignKey['referenced_columns'] = array_values($foreignKey['referenced_columns']);
            }
        }

        return $foreignKeys;
    }

    /** @return array<string, array<string, string>> */
    private function checks(PDO $pdo): array
    {
        $statement = $pdo->query("SELECT tc.TABLE_NAME, tc.CONSTRAINT_NAME, cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc INNER JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME WHERE tc.CONSTRAINT_SCHEMA = DATABASE() AND tc.CONSTRAINT_TYPE = 'CHECK'");
        $checks = [];
        foreach ($statement->fetchAll() as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? '');
            $name = (string) ($row['CONSTRAINT_NAME'] ?? '');
            if ($table !== '' && $name !== '') {
                $checks[$table][$name] = (string) ($row['CHECK_CLAUSE'] ?? '');
            }
        }

        return $checks;
    }

    /** @return array<string, array{engine:string,collation:string}> */
    private function tableMetadata(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = \'BASE TABLE\'');
        $metadata = [];
        foreach ($statement->fetchAll() as $row) {
            $table = (string) ($row['TABLE_NAME'] ?? '');
            if ($table !== '') {
                $metadata[$table] = [
                    'engine' => strtoupper((string) ($row['ENGINE'] ?? '')),
                    'collation' => strtolower((string) ($row['TABLE_COLLATION'] ?? '')),
                ];
            }
        }

        return $metadata;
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
