<?php

declare(strict_types=1);

namespace Installer\Diagnostics;

use Installer\Database\DatabasePreflightException;

final class DiagnosticsGate
{
    public function __construct(private readonly EnvironmentDiagnostics $diagnostics) {}

    /** @return list<DiagnosticResult> */
    public function run(): array
    {
        return $this->diagnostics->run();
    }

    /** @param list<DiagnosticResult> $results */
    public function ready(array $results): bool
    {
        foreach ($results as $result) {
            if ($result->blocksInstallation()) {
                return false;
            }
        }

        return true;
    }

    public function assertReady(): void
    {
        if (! $this->ready($this->run())) {
            throw new DatabasePreflightException('DIAGNOSTICS_CRITICAL_FAILED', 'Critical environment diagnostics did not pass.');
        }
    }
}
