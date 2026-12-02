<?php

declare(strict_types=1);

namespace Updater\Disk;

final class NativeDiskSpaceChecker implements DiskSpaceChecker
{
    public function assertAvailable(string $path, int $requiredBytes): void
    {
        $free = @disk_free_space($path);
        if ($free === false || $free < $requiredBytes) {
            throw new DiskSpaceException('Insufficient private disk space for package verification.');
        }
    }
}
