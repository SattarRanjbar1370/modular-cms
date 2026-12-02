<?php

declare(strict_types=1);

namespace Updater\Operation;

use RuntimeException;
use Updater\Path\PathValidator;

final class FileOperationLock implements OperationLock
{
    /** @var resource|null */
    private $handle = null;

    public function __construct(private readonly string $path) {}

    public function acquire(): void
    {
        PathValidator::assertNoSymlinkComponents($this->path);
        $directory = dirname($this->path);
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('The updater lock directory cannot be created.');
        }
        $this->handle = @fopen($this->path, 'c+');
        if ($this->handle === false || ! flock($this->handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($this->handle)) {
                fclose($this->handle);
            }
            $this->handle = null;
            throw new OperationBusyException('Another updater operation is active.');
        }
        @chmod($this->path, 0600);
    }

    public function release(): void
    {
        if (! is_resource($this->handle)) {
            return;
        }
        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }
}
