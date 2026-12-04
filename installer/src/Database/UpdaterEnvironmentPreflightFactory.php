<?php

declare(strict_types=1);

namespace Installer\Database;

use Installer\Sql\SqlVersionCatalog;
use Installer\Support\Paths;
use PDO;
use Updater\Package\EnvironmentPreflight;
use Updater\Version\VersionCatalog;

final class UpdaterEnvironmentPreflightFactory
{
    public function fromPdo(PDO $pdo, string $projectRoot, VersionCatalog $installed): EnvironmentPreflight
    {
        $inspection = (new DatabasePreflight)->inspect($pdo, false);
        $catalog = new SqlVersionCatalog(new Paths($projectRoot));
        $versions = $catalog->versions();
        $expected = [];
        foreach ($versions as $version) {
            $expected[$version->version] = $version->toArray();
        }
        $history = [];
        foreach ($inspection->history as $row) {
            $history[(int) ($row['version'] ?? 0)] = $row;
        }
        $historyValid = $inspection->status === 'cms_initialized' && $inspection->canProceed && count($history) === count($expected);
        foreach ($expected as $number => $version) {
            $record = $history[$number] ?? null;
            if (! is_array($record) || ($record['status'] ?? null) !== 'applied' || ($record['filename'] ?? null) !== $version['filename'] || ! hash_equals((string) $version['checksum'], (string) ($record['checksum'] ?? ''))) {
                $historyValid = false;
                break;
            }
        }

        return EnvironmentPreflight::fromEvidence(
            $installed->version('schema')->value,
            $historyValid,
            $inspection->serverVersion,
            $inspection->driver,
            $inspection->serverType,
            $inspection->missingStructure === [] && $inspection->foreignTables === [],
        );
    }
}
