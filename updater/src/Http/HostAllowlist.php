<?php

declare(strict_types=1);

namespace Updater\Http;

use InvalidArgumentException;

final readonly class HostAllowlist
{
    /** @param list<string> $hosts */
    public function __construct(array $hosts = ['api.github.com', 'github.com', 'objects.githubusercontent.com'])
    {
        $normalized = [];
        foreach ($hosts as $host) {
            if (! is_string($host) || preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/i', $host) !== 1 || str_contains($host, '*')) {
                throw new InvalidArgumentException('The release host allowlist is invalid.');
            }
            $normalized[] = strtolower($host);
        }
        $this->hosts = array_values(array_unique($normalized));
    }

    /** @var list<string> */
    private array $hosts;

    public function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $port = $parts['port'] ?? null;
        if ($scheme !== 'https' || $host === '' || ! in_array($host, $this->hosts, true) || $port !== null && $port !== 443 || isset($parts['user'], $parts['pass']) || isset($parts['fragment']) || strlen($url) > 2048) {
            throw new InvalidArgumentException('The release URL is not allowed.');
        }
    }
}
