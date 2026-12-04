<?php

declare(strict_types=1);

namespace Updater\Database;

use PDO;
use PDOException;
use Throwable;
use Updater\Backup\BackupException;
use Updater\Path\PathValidator;

final class PdoDatabaseBackup
{
    public function estimateRequiredBytes(PDO $pdo, string $databaseName, int $fileBytes = 0): int
    {
        $this->assertConnection($pdo, $databaseName);
        $this->supportedTables($pdo);
        $size = $pdo->query("SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchColumn();
        $databaseBytes = max(0, (int) $size);

        return max(64 * 1024 * 1024, $fileBytes + ($databaseBytes * 2) + (1024 * 1024));
    }

    /** @return array{size:int,sha256:string,table_count:int,row_count:int} */
    public function create(PDO $pdo, string $destination, string $databaseName): array
    {
        $this->assertConnection($pdo, $databaseName);
        $tables = $this->supportedTables($pdo);
        PathValidator::assertNoSymlinkComponents($destination);
        if (is_link($destination) || file_exists($destination)) {
            throw new BackupException('The database backup destination is not available.');
        }
        $currentDatabase = strtolower((string) $pdo->query('SELECT DATABASE()')->fetchColumn());
        if ($currentDatabase === '' || ! hash_equals(strtolower($databaseName), $currentDatabase)) {
            throw new BackupException('The connected database does not match the requested backup database.');
        }
        $parent = dirname($destination);
        if (! is_dir($parent) && ! @mkdir($parent, 0700, true) && ! is_dir($parent)) {
            throw new BackupException('The database backup directory cannot be created.');
        }
        $output = @fopen($destination, 'xb');
        if ($output === false) {
            throw new BackupException('The database backup file cannot be opened.');
        }
        $transaction = false;
        $completed = false;
        $tableCount = 0;
        $rowCount = 0;
        try {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            if (! $pdo->beginTransaction()) {
                throw new BackupException('A consistent database snapshot could not be started.');
            }
            $transaction = true;
            $this->write($output, "-- Modular CMS PDO backup format 1\nSET FOREIGN_KEY_CHECKS=0;\n");
            foreach ($tables as $table) {
                $quotedTable = $this->quoteIdentifier($table);
                $create = $pdo->query('SHOW CREATE TABLE '.$quotedTable)->fetch(PDO::FETCH_NUM);
                if (! is_array($create) || ! is_string($create[1] ?? null) || trim($create[1]) === '') {
                    throw new BackupException('A database table definition could not be read.');
                }
                $this->write($output, "DROP TABLE IF EXISTS {$quotedTable};\n".$this->terminated((string) $create[1])."\n");
                $columns = $pdo->query('SHOW COLUMNS FROM '.$quotedTable)->fetchAll(PDO::FETCH_NUM);
                $columnNames = [];
                foreach ($columns as $column) {
                    $name = (string) ($column[0] ?? '');
                    $this->assertIdentifier($name);
                    $columnNames[] = $this->quoteIdentifier($name);
                }
                if ($columnNames === []) {
                    throw new BackupException('A database table has no readable columns.');
                }
                $statement = $pdo->query('SELECT * FROM '.$quotedTable);
                $batch = [];
                $batchBytes = 0;
                while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                    $values = [];
                    foreach ($row as $value) {
                        $values[] = $this->quoteValue($pdo, $value);
                    }
                    $rowSql = '('.implode(',', $values).')';
                    $batch[] = $rowSql;
                    $batchBytes += strlen($rowSql);
                    $rowCount++;
                    if (count($batch) >= 100 || $batchBytes >= 1024 * 1024) {
                        $this->writeInsert($output, $quotedTable, $columnNames, $batch);
                        $batch = [];
                        $batchBytes = 0;
                    }
                }
                if ($batch !== []) {
                    $this->writeInsert($output, $quotedTable, $columnNames, $batch);
                }
                $tableCount++;
            }
            $this->write($output, "SET FOREIGN_KEY_CHECKS=1;\n");
            if (! fflush($output)) {
                throw new BackupException('The database backup could not be flushed.');
            }
            if (! $pdo->commit()) {
                throw new BackupException('The consistent database snapshot could not be committed.');
            }
            $transaction = false;
            $completed = true;
        } catch (PDOException|BackupException $exception) {
            throw $exception instanceof BackupException ? $exception : new BackupException('The database backup failed.', 0, $exception);
        } catch (Throwable $exception) {
            throw new BackupException('The database backup failed.', 0, $exception);
        } finally {
            if ($transaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            fclose($output);
            if (! $completed) {
                @unlink($destination);
            }
        }
        $size = @filesize($destination);
        $hash = @hash_file('sha256', $destination);
        if ($size === false || $hash === false || $size < 1) {
            @unlink($destination);
            throw new BackupException('The database backup checksum could not be calculated.');
        }
        @chmod($destination, 0600);

        return ['size' => (int) $size, 'sha256' => strtolower($hash), 'table_count' => $tableCount, 'row_count' => $rowCount];
    }

    private function writeInsert(mixed $output, string $table, array $columns, array $values): void
    {
        $this->write($output, 'INSERT INTO '.$table.' ('.implode(',', $columns).') VALUES '.implode(',', $values).';'."\n");
    }

    private function write(mixed $output, string $content): void
    {
        $length = strlen($content);
        $offset = 0;
        while ($offset < $length) {
            $written = fwrite($output, substr($content, $offset));
            if ($written === false || $written === 0) {
                throw new BackupException('The database backup could not be written.');
            }
            $offset += $written;
        }
    }

    private function quoteValue(PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        $quoted = $pdo->quote((string) $value, PDO::PARAM_STR);
        if ($quoted === false) {
            throw new BackupException('A database value could not be encoded safely.');
        }

        return $quoted;
    }

    private function quoteIdentifier(string $identifier): string
    {
        $this->assertIdentifier($identifier);

        return '`'.str_replace('`', '``', $identifier).'`';
    }

    private function assertIdentifier(string $identifier): void
    {
        if (preg_match('/\A[A-Za-z0-9_]+\z/', $identifier) !== 1) {
            throw new BackupException('The database contains an unsupported identifier.');
        }
    }

    private function terminated(string $sql): string
    {
        $sql = rtrim($sql);

        return str_ends_with($sql, ';') ? $sql : $sql.';';
    }

    private function assertConnection(PDO $pdo, string $databaseName): void
    {
        if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'mysql' || preg_match('/\A[A-Za-z0-9_]+\z/', $databaseName) !== 1) {
            throw new BackupException('A MySQL PDO connection and safe database name are required.');
        }
        $currentDatabase = strtolower((string) $pdo->query('SELECT DATABASE()')->fetchColumn());
        if ($currentDatabase === '' || ! hash_equals(strtolower($databaseName), $currentDatabase)) {
            throw new BackupException('The connected database does not match the requested backup database.');
        }
    }

    /** @return list<string> */
    private function supportedTables(PDO $pdo): array
    {
        try {
            $rows = $pdo->query('SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_NUM);
            $triggers = $pdo->query('SHOW TRIGGERS')->fetch(PDO::FETCH_NUM);
        } catch (PDOException $exception) {
            throw new BackupException('The database contains structures that cannot be inspected safely.', 0, $exception);
        }
        if ($triggers !== false) {
            throw new BackupException('Database triggers are not supported by the portable backup format.');
        }
        $tables = [];
        foreach ($rows as $row) {
            $table = (string) ($row[0] ?? '');
            $type = strtoupper((string) ($row[1] ?? ''));
            if ($type !== 'BASE TABLE') {
                throw new BackupException('Database views and non-table objects are not supported by the portable backup format.');
            }
            $this->assertIdentifier($table);
            $tables[] = $table;
        }

        return $tables;
    }
}
