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
    public function __construct(
        private string $schemaVersion,
        private bool $sqlHistoryValid,
        private ?string $databaseVersion = null,
        private string $databaseDriver = 'mysql',
        private string $databaseType = 'mysql',
        private bool $structureValid = true,
    ) {}

    public static function fromEvidence(
        string $schemaVersion,
        bool $sqlHistoryValid,
        string $databaseVersion,
        string $databaseDriver = 'mysql',
        string $databaseType = 'mysql',
        bool $structureValid = true,
    ): self {
        return new self($schemaVersion, $sqlHistoryValid, $databaseVersion, strtolower($databaseDriver), strtolower($databaseType), $structureValid);
    }

    public function schemaVersion(): string
    {
        return $this->schemaVersion;
    }

    public function sqlHistoryIsValid(): bool
    {
        return $this->sqlHistoryValid;
    }

    public function databaseVersion(): ?string
    {
        return $this->databaseVersion;
    }

    public function databaseDriver(): string
    {
        return $this->databaseDriver;
    }

    public function databaseType(): string
    {
        return $this->databaseType;
    }

    public function structureIsValid(): bool
    {
        return $this->structureValid;
    }

    public function assertCompatible(ReleaseManifest $manifest): void
    {
        if (! $this->sqlHistoryValid || ! $this->structureValid || $this->databaseVersion === null || $this->databaseVersion === '') {
            throw new PackageAcquisitionException('The installed SQL history is not valid for update acceptance.');
        }
        if ($this->databaseDriver !== 'mysql' || $this->databaseType !== 'mysql') {
            throw new PackageAcquisitionException('The installed database is not a supported MySQL environment.');
        }
        if ($manifest->sourceSchemaVersion() !== '*' && ! SemanticVersion::fromString($this->schemaVersion)->satisfies($manifest->sourceSchemaVersion())) {
            throw new PackageAcquisitionException('The installed schema version is not compatible with the release package.');
        }
    }
}
