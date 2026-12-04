<?php

declare(strict_types=1);

namespace Updater\Maintenance;

use PDO;
use Throwable;

final class MaintenanceLease
{
    private bool $released = false;

    /** @param resource $handle */
    public function __construct(
        private mixed $handle,
        private readonly ?PDO $pdo = null,
        private readonly ?string $databaseLock = null,
        private readonly ?string $marker = null,
    ) {}

    public function release(bool $preserveMarker = false): void
    {
        if ($this->released) {
            return;
        }
        $this->released = true;

        if (! $preserveMarker && $this->marker !== null && is_file($this->marker) && ! is_link($this->marker)) {
            @unlink($this->marker);
        }
        if ($this->pdo instanceof PDO && $this->databaseLock !== null) {
            try {
                $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                $statement->execute(['lock_name' => $this->databaseLock]);
            } catch (Throwable) {
                // The database connection may already have been closed.
            }
        }
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
        $this->handle = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
