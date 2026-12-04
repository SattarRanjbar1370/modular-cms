<?php

declare(strict_types=1);

namespace Updater\Security;

use Updater\Manifest\ReleaseManifest;
use Updater\Path\PathValidator;

final readonly class ProtectedPathPolicy
{
    /** @var list<string> */
    private const REQUIRED = [
        '.env',
        '.env.*',
        'storage',
        'public/storage',
        'public_html/storage',
        'public_html/uploads',
        'public_html/media',
        'bootstrap/cache',
        'backups',
        'storage/backups',
        'storage/installer',
        'storage/private',
        'storage/framework',
        'storage/logs',
        'storage/app',
        'themes',
        'resources/themes',
        'updater/trust-store.json',
        'updater/state',
        'updater/operations',
        'updater/backups',
        '.git',
    ];

    /** @param list<string> $paths */
    public function __construct(array $paths = [])
    {
        $merged = array_values(array_unique(array_merge(self::REQUIRED, $paths)));
        foreach ($merged as $path) {
            PathValidator::relative(str_ends_with($path, '.*') ? substr($path, 0, -2) : $path);
        }
        $this->paths = $merged;
    }

    /** @var list<string> */
    private array $paths;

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
