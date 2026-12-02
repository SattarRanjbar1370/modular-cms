<?php

declare(strict_types=1);

namespace Installer\Sql;

use RuntimeException;

final class SqlCatalogException extends RuntimeException
{
    public function __construct(private readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
