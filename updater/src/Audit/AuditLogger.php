<?php

declare(strict_types=1);

namespace Updater\Audit;

interface AuditLogger
{
    /** @param array<string, mixed> $metadata */
    public function record(string $action, array $metadata = []): void;
}
