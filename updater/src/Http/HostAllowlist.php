<?php

declare(strict_types=1);

namespace Updater\Http;

use InvalidArgumentException;

final readonly class HostAllowlist
{
    /** @param list<string> $hosts */
    public function __construct(private array $hosts = ['api.github.com', 'github.com', 'objects.githubusercontent.com']) {}

    public function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $port = $parts['port'] ?? null;
        if ($scheme !== 'https' || $host === '' || ! in_array($host, $this->hosts, true) || $port !== null && $port !== 443 || isset($parts['user'], $parts['pass'])) {
            throw new InvalidArgumentException('The release URL is not allowed.');
        }
    }
}
