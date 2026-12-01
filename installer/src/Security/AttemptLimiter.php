<?php

declare(strict_types=1);

namespace Installer\Security;

use Installer\Support\JsonFileStore;
use Installer\Support\Paths;

final class AttemptLimiter
{
    private readonly JsonFileStore $store;

    public function __construct(Paths $paths, private readonly int $window, private readonly int $maxAttempts)
    {
        $this->store = new JsonFileStore($paths->loginAttemptsFile(), $paths);
    }

    public function allowed(string $key): bool
    {
        $now = time();
        $data = $this->prune($this->store->read(), $now);
        $entry = $data[$this->fingerprint($key)] ?? null;

        return ! is_array($entry) || (int) ($entry['locked_until'] ?? 0) <= $now;
    }

    public function failure(string $key): void
    {
        $now = time();
        $data = $this->prune($this->store->read(), $now);
        $fingerprint = $this->fingerprint($key);
        $entry = $data[$fingerprint] ?? ['count' => 0, 'first_at' => $now, 'locked_until' => 0];
        $entry['count'] = (int) $entry['count'] + 1;
        if ($entry['count'] >= $this->maxAttempts) {
            $entry['locked_until'] = $now + $this->window;
        }
        $data[$fingerprint] = $entry;
        $this->store->write($data);
    }

    public function clear(string $key): void
    {
        $data = $this->store->read();
        unset($data[$this->fingerprint($key)]);
        $this->store->write($data);
    }

    /** @param array<string, mixed> $data */
    private function prune(array $data, int $now): array
    {
        foreach ($data as $key => $entry) {
            if (! is_array($entry) || ((int) ($entry['first_at'] ?? 0) + $this->window) < $now) {
                unset($data[$key]);
            }
        }

        return $data;
    }

    private function fingerprint(string $key): string
    {
        return hash('sha256', $key);
    }
}
