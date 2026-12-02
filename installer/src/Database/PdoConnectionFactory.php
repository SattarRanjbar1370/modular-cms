<?php

declare(strict_types=1);

namespace Installer\Database;

use PDO;
use PDOException;

final class PdoConnectionFactory
{
    public function connect(DatabaseConfig $config): PDO
    {
        if (! extension_loaded('pdo_mysql')) {
            throw new DatabaseConnectionException('MYSQL_EXTENSION_MISSING', 'MySQL support is not available.');
        }

        try {
            $pdo = new PDO($config->dsn(), $config->username, $config->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

            return $pdo;
        } catch (PDOException) {
            throw new DatabaseConnectionException('DB_CONNECTION_FAILED', 'Database connection failed.');
        }
    }
}
