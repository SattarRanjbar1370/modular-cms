<?php

declare(strict_types=1);

namespace Updater\Http;

interface HttpTransport
{
    public function get(string $url, int $timeoutSeconds = 10): HttpResponse;
}
