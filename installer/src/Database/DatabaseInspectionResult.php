<?php

declare(strict_types=1);

namespace Installer\Database;

final class DatabaseInspectionResult
{
    /** @param list<string> $missingPermissions */
    /** @param list<string> $foreignTables */
    /** @param list<string> $missingStructure */
    /** @param list<array<string, mixed>> $history */
    public function __construct(
        public readonly string $status,
        public readonly bool $canProceed,
        public readonly string $driver,
        public readonly string $serverVersion,
        public readonly string $serverType,
        public readonly string $charset,
        public readonly string $collation,
        public readonly int $tableCount,
        public readonly array $missingPermissions = [],
        public readonly array $foreignTables = [],
        public readonly array $missingStructure = [],
        public readonly array $history = [],
        public readonly string $message = '',
        public readonly ?string $errorCode = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'can_proceed' => $this->canProceed,
            'driver' => $this->driver,
            'server_version' => $this->serverVersion,
            'server_type' => $this->serverType,
            'charset' => $this->charset,
            'collation' => $this->collation,
            'table_count' => $this->tableCount,
            'missing_permissions' => $this->missingPermissions,
            'foreign_tables' => $this->foreignTables,
            'missing_structure' => $this->missingStructure,
            'history' => $this->history,
            'message' => $this->message,
            'error_code' => $this->errorCode,
        ];
    }
}
