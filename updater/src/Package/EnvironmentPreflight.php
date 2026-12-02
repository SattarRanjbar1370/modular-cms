<?php

declare(strict_types=1);

namespace Updater\Package;

use Updater\Manifest\ReleaseManifest;
use Updater\Version\SemanticVersion;

/**
 * Immutable evidence collected from the installed database before package acceptance.
 * The caller must build this from the existing installer/database preflight; it is
 * deliberately not derived from request, browser, or package data.
 */
final readonly class EnvironmentPreflight
{
    public function __construct(private string $schemaVersion, private bool $sqlHistoryValid) {}

    public function assertCompatible(ReleaseManifest $manifest): void
    {
        if (! $this->sqlHistoryValid) {
            throw new PackageAcquisitionException('The installed SQL history is not valid for update acceptance.');
        }
        if ($manifest->sourceSchemaVersion() !== '*' && ! SemanticVersion::fromString($this->schemaVersion)->satisfies($manifest->sourceSchemaVersion())) {
            throw new PackageAcquisitionException('The installed schema version is not compatible with the release package.');
        }
    }
}
