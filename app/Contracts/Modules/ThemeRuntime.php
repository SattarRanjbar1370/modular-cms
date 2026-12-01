<?php

namespace App\Contracts\Modules;

use App\Models\Agent;
use App\Models\User;

interface ThemeRuntime
{
    /** @return array{id: string, name: string, version: string, compatible_core: string}|null */
    public function active(): ?array;

    /** @return array<string, mixed> */
    public function settings(): array;

    public function activate(User|Agent $actor, string $themeId): void;

    /** @param array<string, mixed> $publishedContext */
    public function render(string $view, array $publishedContext): string;

    /** @return array<string, mixed> */
    public function fallback(string $view, array $publishedContext): array;
}
