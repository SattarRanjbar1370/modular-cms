<?php

declare(strict_types=1);

namespace Updater\Version;

use InvalidArgumentException;

final readonly class VersionCatalog
{
    private const COMPONENTS = ['core', 'schema', 'installer', 'updater', 'modules', 'themes'];

    /** @param array<string, mixed> $values */
    private function __construct(private array $values) {}

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        foreach (['product_id', 'product_name', 'schema_sql_level'] as $key) {
            if (! isset($values[$key]) || (! is_string($values[$key]) && ! is_int($values[$key]))) {
                throw new InvalidArgumentException("Version catalog field {$key} is required.");
            }
        }
        if (! preg_match('/^[a-z0-9][a-z0-9._-]*$/', (string) $values['product_id'])) {
            throw new InvalidArgumentException('Version catalog product_id is invalid.');
        }
        foreach (self::COMPONENTS as $component) {
            if (! isset($values[$component]) || ! is_string($values[$component])) {
                throw new InvalidArgumentException("Version catalog component {$component} is required.");
            }
            SemanticVersion::fromString($values[$component]);
        }
        if ((int) $values['schema_sql_level'] < 1) {
            throw new InvalidArgumentException('Version catalog schema_sql_level is invalid.');
        }

        return new self($values);
    }

    public static function fromProjectRoot(string $root): self
    {
        $file = rtrim($root, '\\/').DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'version.php';
        if (! is_file($file) || is_link($file)) {
            throw new InvalidArgumentException('The canonical version catalog is unavailable.');
        }
        $values = require $file;
        if (! is_array($values)) {
            throw new InvalidArgumentException('The canonical version catalog is invalid.');
        }

        return self::fromArray($values);
    }

    public function productId(): string
    {
        return (string) $this->values['product_id'];
    }

    public function productName(): string
    {
        return (string) $this->values['product_name'];
    }

    public function version(string $component): SemanticVersion
    {
        if (! in_array($component, self::COMPONENTS, true)) {
            throw new InvalidArgumentException("Unknown version component {$component}.");
        }

        return SemanticVersion::fromString((string) $this->values[$component]);
    }

    public function schemaSqlLevel(): int
    {
        return (int) $this->values['schema_sql_level'];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->values;
    }
}
