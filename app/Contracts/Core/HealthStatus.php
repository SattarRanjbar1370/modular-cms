<?php

namespace App\Contracts\Core;

interface HealthStatus
{
    /** @return array{status: string, checks: array<string, string>} */
    public function check(): array;
}
