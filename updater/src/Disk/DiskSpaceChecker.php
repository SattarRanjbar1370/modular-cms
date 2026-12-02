<?php

declare(strict_types=1);

namespace Updater\Disk;

interface DiskSpaceChecker
{
    public function assertAvailable(string $path, int $requiredBytes): void;
}
