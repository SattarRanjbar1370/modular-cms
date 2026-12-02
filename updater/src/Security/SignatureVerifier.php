<?php

declare(strict_types=1);

namespace Updater\Security;

use Updater\Manifest\ReleaseManifest;

interface SignatureVerifier
{
    public function verify(ReleaseManifest $manifest): void;
}
