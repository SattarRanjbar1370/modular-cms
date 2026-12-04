<?php

declare(strict_types=1);

namespace Updater\Apply;

use PDO;
use Updater\Package\VerifiedPackage;

interface UpdateHealthChecker
{
    public function assertHealthy(PDO $pdo, string $databaseName, VerifiedPackage $package): void;
}
