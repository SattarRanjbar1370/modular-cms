<?php

declare(strict_types=1);

namespace Updater\Operation;

interface OperationLock
{
    public function acquire(): void;

    public function release(): void;
}
