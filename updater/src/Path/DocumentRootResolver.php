<?php

declare(strict_types=1);

namespace Updater\Path;

use RuntimeException;

final class DocumentRootResolver
{
    public static function resolve(string $projectRoot, ?string $documentRoot = null): string
    {
        $projectRoot = realpath($projectRoot);
        if ($projectRoot === false) {
            throw new RuntimeException('The updater project root is unavailable.');
        }
        $configured = $documentRoot ?? ($_SERVER['DOCUMENT_ROOT'] ?? null);
        if (is_string($configured) && trim($configured) !== '') {
            $resolved = realpath($configured);
            if ($resolved === false) {
                throw new RuntimeException('The configured document root is unavailable.');
            }
            self::assertSafe($projectRoot, $resolved);

            return $resolved;
        }
        foreach ([$projectRoot.DIRECTORY_SEPARATOR.'public', $projectRoot.DIRECTORY_SEPARATOR.'public_html', dirname($projectRoot).DIRECTORY_SEPARATOR.'public_html'] as $candidate) {
            $resolved = realpath($candidate);
            if ($resolved !== false) {
                self::assertSafe($projectRoot, $resolved);

                return $resolved;
            }
        }

        throw new RuntimeException('The real document root could not be determined.');
    }

    public static function assertOutside(string $projectRoot, string $path, ?string $documentRoot = null): void
    {
        $root = self::resolve($projectRoot, $documentRoot);
        $candidate = realpath($path) ?: $path;
        if (PathValidator::within($root, $candidate)) {
            throw new PathValidationException('The private updater path is inside the public document root.');
        }
    }

    private static function assertSafe(string $projectRoot, string $documentRoot): void
    {
        if (PathValidator::within($documentRoot, $projectRoot)) {
            throw new RuntimeException('The project root is exposed through the public document root.');
        }
    }
}
