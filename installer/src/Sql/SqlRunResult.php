<?php

declare(strict_types=1);

namespace Installer\Sql;

final class SqlRunResult
{
    /** @param list<array<string, mixed>> $versions */
    public function __construct(public readonly string $status, public readonly array $versions) {}

    /** @return array{run_status:string,versions:list<array<string,mixed>>} */
    public function toArray(): array
    {
        return ['run_status' => $this->status, 'versions' => $this->versions];
    }
}
