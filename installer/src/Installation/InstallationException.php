<?php

declare(strict_types=1);

namespace Installer\Installation;

use RuntimeException;

final class InstallationException extends RuntimeException
{
    public function __construct(private readonly string $codeName, string $message)
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->codeName;
    }
}
