<?php

declare(strict_types=1);

namespace Updater\Apply;

use PDO;
use Updater\Package\VerifiedPackage;

interface SchemaUpdateRunner
{
    public function run(PDO $pdo, VerifiedPackage $package): void;
}
