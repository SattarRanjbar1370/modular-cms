<?php

declare(strict_types=1);

namespace Updater\Package;

use Updater\Manifest\ReleaseManifest;

final readonly class PackageInspection
{
    public function __construct(public ReleaseManifest $manifest, public int $uncompressedBytes, public int $fileCount) {}
}
