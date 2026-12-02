<?php

declare(strict_types=1);

namespace Updater\Package;

final readonly class PackageLimits
{
    public function __construct(
        public int $maxCompressedBytes = 100_000_000,
        public int $maxUncompressedBytes = 400_000_000,
        public int $maxFileCount = 10_000,
        public int $maxSingleFileBytes = 100_000_000,
        public int $maxCompressionRatio = 200,
    ) {}
}
