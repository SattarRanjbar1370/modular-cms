<?php

declare(strict_types=1);

namespace Updater\Backup;

use DateTimeImmutable;
use JsonException;
use Updater\Path\PathValidationException;
use Updater\Path\PathValidator;
use Updater\Version\SemanticVersion;

final readonly class BackupManifest
{
    /** @param array<string, mixed> $data */
    private function __construct(private array $data) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        foreach (['format_version', 'product_id', 'core_version', 'schema_version', 'operation_id', 'created_at', 'files', 'database'] as $field) {
            if (! array_key_exists($field, $data)) {
                throw new BackupException("Backup manifest field {$field} is required.");
            }
        }
        if ($data['format_version'] !== 1 || ! is_string($data['product_id']) || ! preg_match('/^[a-z0-9][a-z0-9._-]*$/', $data['product_id'])) {
            throw new BackupException('Backup manifest metadata is invalid.');
        }
        try {
            SemanticVersion::fromString((string) $data['core_version']);
            SemanticVersion::fromString((string) $data['schema_version']);
        } catch (\InvalidArgumentException $exception) {
            throw new BackupException('Backup manifest versions are invalid.', 0, $exception);
        }
        if (! is_string($data['operation_id']) || preg_match('/^[a-f0-9]{32}$/', $data['operation_id']) !== 1 || ! is_string($data['created_at']) || DateTimeImmutable::createFromFormat(DateTimeImmutable::ATOM, $data['created_at']) === false) {
            throw new BackupException('Backup manifest identity or timestamp is invalid.');
        }
        if (! is_array($data['files']) || ! array_is_list($data['files'])) {
            throw new BackupException('Backup manifest files are invalid.');
        }
        $paths = [];
        foreach ($data['files'] as $file) {
            if (! is_array($file) || ! is_string($file['path'] ?? null) || ! is_int($file['size'] ?? null) || $file['size'] < 0 || ! is_string($file['sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/i', $file['sha256']) !== 1 || ! is_int($file['mode'] ?? null)) {
                throw new BackupException('Backup manifest file metadata is invalid.');
            }
            try {
                $paths[] = PathValidator::relative($file['path']);
            } catch (PathValidationException $exception) {
                throw new BackupException('Backup manifest contains an unsafe path.', 0, $exception);
            }
            if ($file['mode'] < 0 || $file['mode'] > 0777) {
                throw new BackupException('Backup manifest file mode is invalid.');
            }
        }
        try {
            PathValidator::unique($paths);
        } catch (PathValidationException $exception) {
            throw new BackupException('Backup manifest contains duplicate paths.', 0, $exception);
        }
        $database = $data['database'];
        if (! is_array($database) || ($database['file'] ?? null) !== 'database.sql' || ! is_int($database['size'] ?? null) || $database['size'] < 1 || ! is_string($database['sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/i', $database['sha256']) !== 1 || ! is_string($database['database_id_hash'] ?? null) || preg_match('/^[a-f0-9]{64}$/i', $database['database_id_hash']) !== 1 || ! is_int($database['table_count'] ?? null) || $database['table_count'] < 0 || ! is_int($database['row_count'] ?? null) || $database['row_count'] < 0) {
            throw new BackupException('Backup manifest database metadata is invalid.');
        }

        return new self($data);
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new BackupException('Backup manifest JSON is invalid.', 0, $exception);
        }
        if (! is_array($data)) {
            throw new BackupException('Backup manifest JSON must contain an object.');
        }

        return self::fromArray($data);
    }

    /** @return list<array{path:string,size:int,sha256:string,mode:int}> */
    public function files(): array
    {
        return array_map(static fn (array $file): array => [
            'path' => PathValidator::relative($file['path']),
            'size' => $file['size'],
            'sha256' => strtolower($file['sha256']),
            'mode' => $file['mode'],
        ], $this->data['files']);
    }

    /** @return array{file:string,size:int,sha256:string,database_id_hash:string,table_count:int,row_count:int} */
    public function database(): array
    {
        $database = $this->data['database'];

        return [
            'file' => $database['file'],
            'size' => $database['size'],
            'sha256' => strtolower($database['sha256']),
            'database_id_hash' => strtolower($database['database_id_hash']),
            'table_count' => $database['table_count'],
            'row_count' => $database['row_count'],
        ];
    }

    public function productId(): string
    {
        return $this->data['product_id'];
    }

    public function coreVersion(): string
    {
        return $this->data['core_version'];
    }

    public function schemaVersion(): string
    {
        return $this->data['schema_version'];
    }

    public function operationId(): string
    {
        return $this->data['operation_id'];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    public function toJson(): string
    {
        try {
            return json_encode($this->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        } catch (JsonException $exception) {
            throw new BackupException('Backup manifest could not be encoded.', 0, $exception);
        }
    }
}
