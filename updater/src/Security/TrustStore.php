<?php

declare(strict_types=1);

namespace Updater\Security;

interface TrustStore
{
    public function find(string $keyId): ?TrustedKey;
}
