<?php

declare(strict_types=1);

namespace Installer\Database;

use PDO;
use PDOException;

final class DatabaseLock
{
    private ?string $lockName = null;

    private bool $acquired = false;

    public function acquire(PDO $pdo, DatabaseConfig $config, int $timeout = 5): bool
    {
        if ($this->acquired) {
            return true;
        }
        try {
            $this->lockName = $config->lockName();
            $statement = $pdo->prepare('SELECT GET_LOCK(:lock_name, :timeout)');
            $statement->execute(['lock_name' => $this->lockName, 'timeout' => $timeout]);
            $this->acquired = (int) $statement->fetchColumn() === 1;

            return $this->acquired;
        } catch (PDOException) {
            $this->lockName = null;
            $this->acquired = false;

            return false;
        }
    }

    public function release(PDO $pdo): void
    {
        if (! $this->acquired || $this->lockName === null) {
            return;
        }
        try {
            $statement = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $statement->execute(['lock_name' => $this->lockName]);
        } catch (PDOException) {
            // Closing the PDO connection also releases the advisory lock.
        } finally {
            $this->lockName = null;
            $this->acquired = false;
        }
    }
}
