<?php

declare(strict_types=1);

namespace Updater\Cache;

interface ReleaseCache
{
    /** @return array<string, mixed>|null */
    public function load(string $key, int $maxAgeSeconds): ?array;

    /** @param array<string, mixed> $payload */
    public function store(string $key, array $payload): void;

    public function clear(string $key): void;
}
