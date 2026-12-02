<?php

declare(strict_types=1);

namespace Updater\Discovery;

use Updater\Provider\ReleaseCandidate;

final readonly class DiscoveryResult
{
    public const UP_TO_DATE = 'up_to_date';

    public const UPDATE_AVAILABLE = 'update_available';

    public const INCOMPATIBLE = 'incompatible';

    public const FAILED = 'failed';

    public function __construct(
        public string $status,
        public ?ReleaseCandidate $candidate = null,
        public bool $fromCache = false,
        public ?string $reason = null,
    ) {}

    public function hasUpdate(): bool
    {
        return $this->status === self::UPDATE_AVAILABLE && $this->candidate !== null;
    }
}
