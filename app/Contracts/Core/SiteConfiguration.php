<?php

namespace App\Contracts\Core;

interface SiteConfiguration
{
    public function get(string $key, mixed $default = null): mixed;

    /** @return array<string, mixed> */
    public function all(): array;
}
