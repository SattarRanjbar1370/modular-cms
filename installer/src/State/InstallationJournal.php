<?php

declare(strict_types=1);

namespace Installer\State;

use Installer\Support\JsonFileStore;
use Installer\Support\PathGuard;
use Installer\Support\Paths;
use RuntimeException;

final class InstallationJournal
{
    private readonly JsonFileStore $store;

    public function __construct(private readonly Paths $paths)
    {
        $this->store = new JsonFileStore($paths->installationJournalFile(), $paths);
    }

    /** @return array<string, mixed>|null */
    public function current(): ?array
    {
        if (! is_file($this->paths->installationJournalFile())) {
            return null;
        }

        $journal = $this->store->read([]);

        return $journal === [] ? null : $journal;
    }

    /** @param array<string, mixed> $journal */
    public function write(array $journal): void
    {
        $this->store->write($journal);
    }

    public function clear(): void
    {
        $file = $this->paths->installationJournalFile();
        if (is_link($file)) {
            throw new RuntimeException('The installation journal cannot be a symlink.');
        }
        if (is_file($file) && ! unlink($file)) {
            throw new RuntimeException('The installation journal cannot be removed.');
        }
        PathGuard::assertWithin($this->paths->stateDirectory(), $this->paths->ensureStateDirectory());
    }
}
