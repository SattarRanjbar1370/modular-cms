<?php

namespace App\Contracts\Core;

use App\Models\Module;

interface ModuleRegistry
{
    /** @return list<Module> */
    public function all(bool $enabledOnly = false): array;

    public function find(string $slug): ?Module;

    /** @param array<string, mixed> $definition */
    public function register(array $definition): Module;

    public function setEnabled(string $slug, bool $enabled): Module;

    /** @return array{slug: string, status: string, details: array<string, mixed>} */
    public function health(string $slug): array;
}
