<?php

declare(strict_types=1);

namespace Updater\Http;

use RuntimeException;

final readonly class NativeHttpTransport implements HttpTransport
{
    public function __construct(private HostAllowlist $allowlist = new HostAllowlist, private int $maxBodyBytes = 2_000_000) {}

    public function get(string $url, int $timeoutSeconds = 10): HttpResponse
    {
        $this->allowlist->assertAllowed($url);
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => max(1, $timeoutSeconds),
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
                'header' => "Accept: application/vnd.github+json\r\nUser-Agent: ModularCMS-Updater/4.1\r\n",
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            throw new RuntimeException('The release provider could not be reached.');
        }
        if (strlen($body) > $this->maxBodyBytes) {
            throw new RuntimeException('The release response exceeds the configured size limit.');
        }
        $headers = [];
        $status = 0;
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('/^HTTP\\/\\S+\\s+(\\d{3})/', $header, $match) === 1) {
                $status = (int) $match[1];

                continue;
            }
            if (str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return new HttpResponse($status, $body, $headers);
    }
}
