<?php

declare(strict_types=1);

namespace Installer\Installation;

final class InstallationResult
{
    public function __construct(
        public readonly int $ownerId,
        public readonly string $ownerEmail,
        public readonly bool $recovered,
    ) {}
}
