<?php

declare(strict_types=1);

namespace Updater\Database;

use PDO;
use Throwable;
use Updater\Backup\BackupException;
use Updater\Path\PathValidator;

final class PdoDatabaseRestorer
{
    public function restore(PDO $pdo, string $source, string $databaseName): void
    {
        if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'mysql' || preg_match('/\A[A-Za-z0-9_]+\z/', $databaseName) !== 1) {
            throw new BackupException('A MySQL PDO connection and safe database name are required.');
        }
        PathValidator::assertRegularFile($source);
        $currentDatabase = strtolower((string) $pdo->query('SELECT DATABASE()')->fetchColumn());
        if ($currentDatabase === '' || ! hash_equals(strtolower($databaseName), $currentDatabase)) {
            throw new BackupException('The connected database does not match the recovery database.');
        }
        $input = @fopen($source, 'rb');
        if ($input === false) {
            throw new BackupException('The database backup could not be opened.');
        }
        $header = fread($input, 64);
        if ($header === false || ! str_starts_with($header, '-- Modular CMS PDO backup format 1')) {
            fclose($input);
            throw new BackupException('The database backup format is invalid.');
        }
        rewind($input);
        $foreignKeysDisabled = false;
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $foreignKeysDisabled = true;
            foreach ($this->tables($pdo) as $table) {
                $pdo->exec('DROP TABLE IF EXISTS '.$this->quoteIdentifier($table));
            }
            $statementCount = 0;
            foreach (SqlStatementParser::stream($input) as $statement) {
                $pdo->exec($statement);
                $statementCount++;
            }
            if ($statementCount === 0) {
                throw new BackupException('The database backup contains no statements.');
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            $foreignKeysDisabled = false;
        } catch (Throwable $exception) {
            if ($exception instanceof BackupException) {
                throw $exception;
            }
            throw new BackupException('The database recovery failed.', 0, $exception);
        } finally {
            if ($foreignKeysDisabled) {
                try {
                    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
                } catch (PDOException) {
                    // The recovery state remains controlled by RecoveryService.
                }
            }
            fclose($input);
        }
    }

    /** @return list<string> */
    private function tables(PDO $pdo): array
    {
        $rows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        $tables = [];
        foreach ($rows as $row) {
            $table = (string) ($row[0] ?? '');
            if (preg_match('/\A[A-Za-z0-9_]+\z/', $table) !== 1) {
                throw new BackupException('The recovery database contains an unsupported table name.');
            }
            $tables[] = $table;
        }

        return $tables;
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }
}
