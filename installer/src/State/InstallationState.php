<?php

declare(strict_types=1);

namespace Installer\State;

use Installer\Diagnostics\DiagnosticResult;
use Installer\Support\JsonFileStore;
use Installer\Support\Paths;
use RuntimeException;

final class InstallationState
{
    private const STATUSES = ['not_started', 'diagnostics_running', 'diagnostics_failed', 'diagnostics_passed', 'database_pending', 'installation_in_progress', 'installed', 'failed'];

    private readonly JsonFileStore $store;

    public function __construct(Paths $paths, private readonly InstallationMarker $marker)
    {
        $this->store = new JsonFileStore($paths->stateFile(), $paths);
    }

    /** @return array<string, mixed> */
    public function current(): array
    {
        $state = $this->store->read([
            'status' => 'not_started',
            'updated_at' => null,
            'diagnostics' => null,
        ]);

        if ($this->marker->isInstalled()) {
            $state['status'] = 'installed';
        } elseif (($state['status'] ?? null) === 'installed') {
            // An editable state.json must never lock the installer.
            $state['status'] = 'not_started';
        }

        return $state;
    }

    /** @param list<DiagnosticResult> $results */
    public function recordDiagnostics(array $results): array
    {
        if ($this->marker->isInstalled()) {
            throw new RuntimeException('The application is already installed.');
        }
        $blocking = array_values(array_filter($results, static fn (DiagnosticResult $result): bool => $result->blocksInstallation()));
        $state = $this->current();
        $state['status'] = $blocking === [] ? 'diagnostics_passed' : 'diagnostics_failed';
        $state['updated_at'] = gmdate(DATE_ATOM);
        $state['diagnostics'] = [
            'last_run_at' => $state['updated_at'],
            'passed' => count(array_filter($results, static fn (DiagnosticResult $result): bool => $result->status === 'passed')),
            'warnings' => count(array_filter($results, static fn (DiagnosticResult $result): bool => $result->status === 'warning')),
            'failed_required' => count($blocking),
        ];
        $this->store->write($state);

        return $state;
    }

    public function beginDiagnostics(): array
    {
        if ($this->marker->isInstalled()) {
            throw new RuntimeException('The application is already installed.');
        }
        $state = $this->current();
        $state['status'] = 'diagnostics_running';
        $state['updated_at'] = gmdate(DATE_ATOM);
        $this->store->write($state);

        return $state;
    }
}
