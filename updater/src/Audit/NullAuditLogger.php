<?php

declare(strict_types=1);

namespace Updater\Audit;

final class NullAuditLogger implements AuditLogger
{
    public function record(string $action, array $metadata = []): void {}
}
