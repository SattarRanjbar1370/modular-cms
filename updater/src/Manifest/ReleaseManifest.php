<?php

declare(strict_types=1);

namespace Updater\Manifest;

use DateTimeImmutable;
use JsonException;
use Updater\Path\PathValidationException;
use Updater\Path\PathValidator;
use Updater\Version\SemanticVersion;
use Updater\Version\VersionCatalog;

final readonly class ReleaseManifest
{
    /** @param array<string, mixed> $data */
    private function __construct(private array $data) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        if (($data['manifest_version'] ?? null) !== 1) {
            throw new ManifestValidationException('Unsupported manifest_version.');
        }
        foreach (['product_id', 'version', 'compatible_source_versions', 'minimum_php', 'minimum_updater_version', 'required_php_extensions', 'compatible_database_versions', 'source_schema_version', 'target_schema_version', 'release_date', 'changelog', 'files', 'signature', 'database_changes', 'deprecated_files', 'protected_paths'] as $field) {
            if (! array_key_exists($field, $data)) {
                throw new ManifestValidationException("Manifest field {$field} is required.");
            }
        }
        if (! is_string($data['product_id']) || ! preg_match('/^[a-z0-9][a-z0-9._-]*$/', $data['product_id'])) {
            throw new ManifestValidationException('Manifest product_id is invalid.');
        }
        SemanticVersion::fromString(self::string($data, 'version'));
        SemanticVersion::fromString(self::string($data, 'minimum_php'));
        SemanticVersion::fromString(self::string($data, 'minimum_updater_version'));
        self::phpExtensions($data['required_php_extensions']);
        foreach (['compatible_source_versions', 'compatible_database_versions'] as $field) {
            self::listOfConstraints($data[$field], $field);
        }
        self::versionOrWildcard($data['source_schema_version'], 'source_schema_version');
        if (! is_string($data['target_schema_version'])) {
            throw new ManifestValidationException('Manifest target_schema_version is invalid.');
        }
        SemanticVersion::fromString($data['target_schema_version']);
        if (! is_string($data['release_date']) || DateTimeImmutable::createFromFormat(DateTimeImmutable::ATOM, $data['release_date']) === false) {
            throw new ManifestValidationException('Manifest release_date must be an ISO-8601 timestamp.');
        }
        if (! is_string($data['changelog']) || mb_strlen($data['changelog']) > 100000) {
            throw new ManifestValidationException('Manifest changelog is invalid.');
        }
        if (! is_array($data['files']) || ! array_is_list($data['files']) || $data['files'] === []) {
            throw new ManifestValidationException('Manifest files must be a non-empty list.');
        }
        $filePaths = [];
        foreach ($data['files'] as $file) {
            if (! is_array($file) || ! isset($file['path'], $file['size'], $file['sha256']) || ! is_string($file['path']) || ! is_int($file['size']) || $file['size'] < 0 || ! is_string($file['sha256']) || preg_match('/^[a-f0-9]{64}$/i', $file['sha256']) !== 1) {
                throw new ManifestValidationException('Manifest file entries are invalid.');
            }
            $filePaths[] = self::safePath($file['path']);
        }
        PathValidator::unique($filePaths);
        if (! is_array($data['signature']) || ! isset($data['signature']['algorithm'], $data['signature']['key_id'], $data['signature']['value']) || $data['signature']['algorithm'] !== 'ed25519' || ! is_string($data['signature']['key_id']) || ! is_string($data['signature']['value']) || trim($data['signature']['value']) === '') {
            throw new ManifestValidationException('Manifest signature metadata is invalid.');
        }
        foreach (['database_changes', 'deprecated_files', 'protected_paths'] as $field) {
            if (! is_array($data[$field]) || ! array_is_list($data[$field])) {
                throw new ManifestValidationException("Manifest {$field} must be a list.");
            }
            foreach ($data[$field] as $path) {
                if (! is_string($path) || preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
                    throw new ManifestValidationException("Manifest {$field} contains a non-string value.");
                }
                if ($field === 'database_changes') {
                    self::safePath($path);
                } else {
                    self::safePath($path);
                }
            }
            if ($field !== 'database_changes') {
                try {
                    PathValidator::unique(array_values($data[$field]));
                } catch (PathValidationException $exception) {
                    throw new ManifestValidationException("Manifest {$field} contains conflicting paths.", 0, $exception);
                }
            }
        }

        return new self($data);
    }

    /** @return array<string, mixed> */
    public static function fromJson(string $json): array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ManifestValidationException('Manifest JSON is invalid.', 0, $exception);
        }
        if (! is_array($data)) {
            throw new ManifestValidationException('Manifest JSON must contain an object.');
        }

        return $data;
    }

    public function productId(): string
    {
        return (string) $this->data['product_id'];
    }

    public function version(): SemanticVersion
    {
        return SemanticVersion::fromString((string) $this->data['version']);
    }

    public function manifestVersion(): int
    {
        return (int) $this->data['manifest_version'];
    }

    /** @return list<string> */
    public function requiredPhpExtensions(): array
    {
        return array_values(array_map('strtolower', $this->data['required_php_extensions']));
    }

    public function sourceSchemaVersion(): string
    {
        return (string) $this->data['source_schema_version'];
    }

    public function targetSchemaVersion(): string
    {
        return (string) $this->data['target_schema_version'];
    }

    /** @return list<string> */
    public function databaseChanges(): array
    {
        return array_values(array_map(static fn (mixed $path): string => PathValidator::relative((string) $path), $this->data['database_changes']));
    }

    /** @return array{algorithm: string, key_id: string, value: string} */
    public function signature(): array
    {
        return [
            'algorithm' => (string) $this->data['signature']['algorithm'],
            'key_id' => (string) $this->data['signature']['key_id'],
            'value' => (string) $this->data['signature']['value'],
        ];
    }

    public function signedBytes(): string
    {
        $unsigned = $this->data;
        unset($unsigned['signature']);

        return self::canonicalJson($unsigned);
    }

    /** @return list<array{path: string, size: int, sha256: string}> */
    public function files(): array
    {
        return array_map(static fn (array $file): array => [
            'path' => PathValidator::relative($file['path']),
            'size' => (int) $file['size'],
            'sha256' => strtolower($file['sha256']),
        ], $this->data['files']);
    }

    /** @return list<string> */
    public function deprecatedFiles(): array
    {
        return array_values(array_map(static fn (mixed $path): string => PathValidator::relative((string) $path), $this->data['deprecated_files']));
    }

    public function isCompatibleWith(VersionCatalog $installed, string $phpVersion, ?string $databaseVersion = null): bool
    {
        foreach ($this->requiredPhpExtensions() as $extension) {
            if (! extension_loaded($extension)) {
                return false;
            }
        }
        if ($this->productId() !== $installed->productId() || ! SemanticVersion::fromString($phpVersion)->satisfies('>='.((string) $this->data['minimum_php'])) || ! $installed->version('updater')->satisfies('>='.((string) $this->data['minimum_updater_version']))) {
            return false;
        }
        if (! $installed->version('core')->satisfies(implode(' || ', $this->constraints('compatible_source_versions')))) {
            return false;
        }
        $sourceSchema = (string) $this->data['source_schema_version'];
        if ($sourceSchema !== '*' && ! $installed->version('schema')->satisfies($sourceSchema)) {
            return false;
        }
        $databaseConstraints = $this->constraints('compatible_database_versions');
        if ($databaseVersion === null) {
            return false;
        }
        if ($databaseVersion !== null && ! SemanticVersion::fromString($databaseVersion)->satisfies(implode(' || ', $databaseConstraints))) {
            return false;
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }

    /** @return list<string> */
    private function constraints(string $field): array
    {
        return array_values(array_map(static fn (mixed $value): string => (string) $value, $this->data[$field]));
    }

    private static function string(array $data, string $field): string
    {
        if (! is_string($data[$field]) || trim($data[$field]) === '') {
            throw new ManifestValidationException("Manifest {$field} is invalid.");
        }

        return trim($data[$field]);
    }

    private static function versionOrWildcard(mixed $value, string $field): void
    {
        if ($value === '*') {
            return;
        }
        if (! is_string($value) || ! SemanticVersion::isValidConstraint($value)) {
            throw new ManifestValidationException("Manifest {$field} is invalid.");
        }
    }

    private static function listOfConstraints(mixed $value, string $field): void
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            throw new ManifestValidationException("Manifest {$field} must be a non-empty list.");
        }
        foreach ($value as $constraint) {
            if (! is_string($constraint) || ! SemanticVersion::isValidConstraint($constraint)) {
                throw new ManifestValidationException("Manifest {$field} contains an invalid constraint.");
            }
        }
    }

    /** @return list<string> */
    private static function phpExtensions(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            throw new ManifestValidationException('Manifest required_php_extensions must be a non-empty list.');
        }
        $extensions = [];
        foreach ($value as $extension) {
            if (! is_string($extension) || preg_match('/^[a-z][a-z0-9_]*$/i', $extension) !== 1) {
                throw new ManifestValidationException('Manifest required_php_extensions contains an invalid extension.');
            }
            $extensions[] = strtolower($extension);
        }
        if (count(array_unique($extensions)) !== count($extensions)) {
            throw new ManifestValidationException('Manifest required_php_extensions contains duplicates.');
        }

        return $extensions;
    }

    private static function canonicalJson(array $data): string
    {
        $normalize = static function (mixed $value) use (&$normalize): mixed {
            if (! is_array($value)) {
                return $value;
            }
            if (array_is_list($value)) {
                return array_map($normalize, $value);
            }
            ksort($value, SORT_STRING);

            return array_map($normalize, $value);
        };

        try {
            return json_encode($normalize($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            throw new ManifestValidationException('Manifest canonicalization failed.', 0, $exception);
        }
    }

    private static function safePath(string $path): string
    {
        try {
            return PathValidator::relative($path);
        } catch (PathValidationException $exception) {
            throw new ManifestValidationException('Manifest contains an unsafe path.', 0, $exception);
        }
    }
}
