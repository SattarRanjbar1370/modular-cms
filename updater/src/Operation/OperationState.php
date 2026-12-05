<?php

declare(strict_types=1);

namespace Updater\Operation;

use InvalidArgumentException;

final readonly class OperationState
{
    public function __construct(
        public string $id,
        public string $mode,
        public string $status,
        public string $createdAt,
        public string $updatedAt,
        public string $stagingPath,
        public ?string $packagePath = null,
        public ?string $errorCode = null,
        public ?string $backupPath = null,
    ) {
        if (preg_match('/^[a-f0-9]{32}$/', $id) !== 1 || ! in_array($mode, ['online', 'offline'], true)) {
            throw new InvalidArgumentException('The updater operation identity is invalid.');
        }
    }

    public function withStatus(string $status, ?string $errorCode = null): self
    {
        return new self($this->id, $this->mode, $status, $this->createdAt, gmdate(DATE_ATOM), $this->stagingPath, $this->packagePath, $errorCode, $this->backupPath);
    }

    public function withPackagePath(string $packagePath): self
    {
        return new self($this->id, $this->mode, $this->status, $this->createdAt, gmdate(DATE_ATOM), $this->stagingPath, $packagePath, $this->errorCode, $this->backupPath);
    }

    public function withBackupPath(string $backupPath): self
    {
        return new self($this->id, $this->mode, $this->status, $this->createdAt, gmdate(DATE_ATOM), $this->stagingPath, $this->packagePath, $this->errorCode, $backupPath);
    }

    public function withoutBackupPath(): self
    {
        return new self($this->id, $this->mode, $this->status, $this->createdAt, gmdate(DATE_ATOM), $this->stagingPath, $this->packagePath, $this->errorCode, null);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'operation_id' => $this->id,
            'mode' => $this->mode,
            'status' => $this->status,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'staging_path' => $this->stagingPath,
            'package_path' => $this->packagePath,
            'error_code' => $this->errorCode,
            'backup_path' => $this->backupPath,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        foreach (['operation_id', 'mode', 'status', 'created_at', 'updated_at', 'staging_path'] as $key) {
            if (! is_string($data[$key] ?? null) || trim($data[$key]) === '') {
                throw new InvalidArgumentException('The updater operation state is invalid.');
            }
        }

        return new self($data['operation_id'], $data['mode'], $data['status'], $data['created_at'], $data['updated_at'], $data['staging_path'], isset($data['package_path']) ? (string) $data['package_path'] : null, isset($data['error_code']) ? (string) $data['error_code'] : null, isset($data['backup_path']) ? (string) $data['backup_path'] : null);
    }
}
