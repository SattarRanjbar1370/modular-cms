<?php

declare(strict_types=1);

namespace Updater\Apply;

final readonly class UpdateApplyResult
{
    public function __construct(
        public string $operationId,
        public string $status,
        public bool $rolledBack = false,
        public ?string $errorCode = null,
    ) {}
}
