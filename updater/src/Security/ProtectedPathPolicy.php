<?php

declare(strict_types=1);

namespace Updater\Security;

use Updater\Manifest\ReleaseManifest;
use Updater\Path\PathValidator;

final readonly class ProtectedPathPolicy
{
    /** @param list<string> $paths */
    public function __construct(private array $paths = [
        '.env',
        '.env.*',
        'storage',
        'public/storage',
        'bootstrap/cache',
        'backups',
        'storage/backups',
        'storage/installer',
        'storage/private',
        'updater/trust-store.json',
    ]) {}

    public function assertAllowed(string $path): void
    {
        $path = PathValidator::relative($path);
        foreach ($this->paths as $protected) {
            if (str_ends_with($protected, '.*')) {
                $prefix = PathValidator::key(substr($protected, 0, -2));
                $blocked = PathValidator::key($path) === $prefix || str_starts_with(PathValidator::key($path), $prefix.'.') || str_starts_with(PathValidator::key($path), $prefix.'/');
            } else {
                $protectedKey = PathValidator::key($protected);
                $blocked = PathValidator::key($path) === $protectedKey || str_starts_with(PathValidator::key($path), $protectedKey.'/');
            }
            if ($blocked) {
                throw new ProtectedPathException('The release package targets a protected local path.');
            }
        }
    }

    public function assertManifestAllowed(ReleaseManifest $manifest): void
    {
        foreach ($manifest->files() as $file) {
            $this->assertAllowed($file['path']);
        }
        foreach ($manifest->deprecatedFiles() as $path) {
            $this->assertAllowed($path);
        }
    }

    /** @return list<string> */
    public function paths(): array
    {
        return $this->paths;
    }
}
