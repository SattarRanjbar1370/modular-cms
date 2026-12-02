<?php

declare(strict_types=1);

namespace Updater\Http;

final readonly class DownloadResult
{
    /** @param array<string, string> $headers */
    public function __construct(public int $status, public int $bytes, public array $headers, public string $finalUrl) {}
}
