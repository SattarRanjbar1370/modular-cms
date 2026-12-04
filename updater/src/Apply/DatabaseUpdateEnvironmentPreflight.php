<?php

declare(strict_types=1);

namespace Updater\Apply;

use Installer\Database\DatabasePreflight;
use Installer\Diagnostics\DiagnosticsGate;
use Installer\Sql\SqlVersionCatalog;
use PDO;
use Throwable;
use Updater\Manifest\ReleaseManifest;
use Updater\Package\EnvironmentPreflight;
use Updater\Version\VersionCatalog;

final class DatabaseUpdateEnvironmentPreflight implements UpdateEnvironmentPreflight
{
    public function __construct(
        private readonly DiagnosticsGate $diagnostics,
        private readonly DatabasePreflight $database,
        private readonly SqlVersionCatalog $catalog,
        private readonly VersionCatalog $installed,
        private readonly EnvironmentPreflight $trustedEvidence,
        private readonly string $phpVersion = PHP_VERSION,
    ) {}

    public function assertReady(PDO $pdo, string $databaseName, ReleaseManifest $manifest): void
    {
        try {
            $this->diagnostics->assertReady();
            if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'mysql' || preg_match('/\A[A-Za-z0-9_]+\z/', $databaseName) !== 1) {
                throw new UpdateApplyException('A supported MySQL connection is required.');
            }
            if (strtolower((string) $pdo->query('SELECT DATABASE()')->fetchColumn()) !== strtolower($databaseName)) {
                throw new UpdateApplyException('The requested database does not match the active connection.');
            }
            $inspection = $this->database->inspect($pdo);
            if (! $inspection->canProceed || $inspection->status !== 'cms_initialized' || $inspection->foreignTables !== [] || $inspection->missingStructure !== []) {
                throw new UpdateApplyException('The installed database is not in a verified CMS state.');
            }
            $this->validateHistory($inspection->history);
            $this->trustedEvidence->assertCompatible($manifest);
            if (! $manifest->isCompatibleWith($this->installed, $this->phpVersion, $this->installed->version('schema')->value)) {
                throw new UpdateApplyException('The release package is incompatible with the installed environment.');
            }
            if (! $manifest->version()->isGreaterThan($this->installed->version('core'))) {
                throw new UpdateApplyException('Downgrade or duplicate core version is not allowed.');
            }
        } catch (UpdateApplyException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new UpdateApplyException('The installed environment could not be verified.', 0, $exception);
        }
    }

    /** @param list<array<string,mixed>> $history */
    private function validateHistory(array $history): void
    {
        $versions = $this->catalog->versions();
        $catalog = [];
        foreach ($versions as $version) {
            $catalog[$version->version] = $version;
        }
        foreach ($history as $row) {
            $number = (int) ($row['version'] ?? 0);
            if (! isset($catalog[$number]) || (string) ($row['filename'] ?? '') !== $catalog[$number]->filename || ! hash_equals($catalog[$number]->checksum, (string) ($row['checksum'] ?? '')) || ($row['status'] ?? '') !== 'applied') {
                throw new UpdateApplyException('The installed SQL history is invalid or incomplete.');
            }
        }
        if (count($history) !== count($versions)) {
            throw new UpdateApplyException('The installed SQL history is incomplete.');
        }
    }
}
