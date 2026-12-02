<?php

declare(strict_types=1);

namespace Updater\Provider;

interface ReleaseProvider
{
    /** @return list<ReleaseCandidate> */
    public function releases(bool $includePrerelease = false): array;

    public function cacheKey(): string;
}
