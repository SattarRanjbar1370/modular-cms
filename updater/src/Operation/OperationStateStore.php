<?php

declare(strict_types=1);

namespace Updater\Operation;

interface OperationStateStore
{
    public function load(string $operationId): ?OperationState;

    public function save(OperationState $state): void;

    public function clear(string $operationId): void;
}
