<?php

namespace App\Contracts\Core;

interface VersionInfo
{
    public function name(): string;

    public function version(): string;

    /** @return array{name: string, version: string, status: string} */
    public function details(): array;
}
