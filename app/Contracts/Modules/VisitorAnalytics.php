<?php

namespace App\Contracts\Modules;

interface VisitorAnalytics
{
    /** @param array<string, mixed> $context */
    public function recordView(string $contentType, int|string $contentId, ?string $visitorKey = null, array $context = []): void;

    /** @return array<string, int|float> */
    public function aggregate(string $contentType, int|string|null $contentId = null, ?string $period = null): array;

    public function enabled(): bool;
}
