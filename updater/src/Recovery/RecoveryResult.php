<?php

declare(strict_types=1);

namespace Updater\Recovery;

final readonly class RecoveryResult
{
    public function __construct(public string $operationId, public string $status, public int $fileCount) {}
}
