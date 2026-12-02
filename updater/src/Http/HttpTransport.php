<?php

declare(strict_types=1);

namespace Updater\Http;

interface HttpTransport
{
    public function get(string $url, int $timeoutSeconds = 10): HttpResponse;

    public function download(string $url, string $destination, int $maxBytes, ?int $expectedBytes = null, int $connectTimeoutSeconds = 10, int $timeoutSeconds = 300): DownloadResult;
}
