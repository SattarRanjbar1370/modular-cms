<?php

declare(strict_types=1);

namespace Updater\Apply;

use PDO;
use Updater\Manifest\ReleaseManifest;

interface UpdateEnvironmentPreflight
{
    public function assertReady(PDO $pdo, string $databaseName, ReleaseManifest $manifest): void;
}
