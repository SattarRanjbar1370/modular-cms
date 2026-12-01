<?php

declare(strict_types=1);

namespace Installer\Security;

use Installer\Support\Paths;

final class InstallationLock
{
    /** @var resource|null */
    private $handle = null;

    public function __construct(private readonly Paths $paths) {}

    public function acquire(): bool
    {
        if ($this->handle !== null) {
            return true;
        }
        $file = $this->paths->ensureStateDirectory().DIRECTORY_SEPARATOR.'install.lock';
        $handle = fopen($file, 'c+');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            return false;
        }
        ftruncate($handle, 0);
        fwrite($handle, json_encode(['pid' => getmypid(), 'started_at' => gmdate(DATE_ATOM)], JSON_THROW_ON_ERROR));
        fflush($handle);
        $this->handle = $handle;

        return true;
    }

    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }
        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
