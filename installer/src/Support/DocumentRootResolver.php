<?php

declare(strict_types=1);

namespace Installer\Support;

use RuntimeException;

final class DocumentRootResolver
{
    public function __construct(private readonly Paths $paths) {}

    public function resolve(?string $configured = null): string
    {
        $documentRoot = $configured ?? ($_SERVER['DOCUMENT_ROOT'] ?? null);
        if (! is_string($documentRoot) || trim($documentRoot) === '') {
            throw new RuntimeException('The web document root is unavailable.');
        }
        $resolved = realpath($documentRoot);
        if ($resolved === false) {
            throw new RuntimeException('The web document root is unavailable.');
        }
        if (PathGuard::isWithin($resolved, $this->paths->projectRoot())) {
            throw new RuntimeException('The project root is exposed through the document root.');
        }

        return $resolved;
    }

    public function isSupportedPublicRoot(string $documentRoot): bool
    {
        $documentRoot = realpath($documentRoot);
        if ($documentRoot === false) {
            return false;
        }
        foreach ([$this->paths->projectRoot().DIRECTORY_SEPARATOR.'public', $this->paths->projectRoot().DIRECTORY_SEPARATOR.'public_html', dirname($this->paths->projectRoot()).DIRECTORY_SEPARATOR.'public_html'] as $candidate) {
            $candidate = realpath($candidate);
            if ($candidate !== false && PathGuard::normalizeForComparison($candidate) === PathGuard::normalizeForComparison($documentRoot)) {
                return true;
            }
        }

        return false;
    }
}
