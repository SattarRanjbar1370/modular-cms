<?php

declare(strict_types=1);

namespace Updater\Package;

use Updater\Manifest\ReleaseManifest;

final readonly class VerifiedPackage
{
    public function __construct(
        public string $operationId,
        public string $packagePath,
        public string $stagingPath,
        public ReleaseManifest $manifest,
        public int $compressedBytes,
        public int $uncompressedBytes,
        public int $fileCount,
    ) {}
}
