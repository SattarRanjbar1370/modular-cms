<?php

declare(strict_types=1);

namespace Updater\Apply;

use Updater\Package\VerifiedPackage;

interface UpdateFileApplier
{
    public function apply(VerifiedPackage $package): void;
}
