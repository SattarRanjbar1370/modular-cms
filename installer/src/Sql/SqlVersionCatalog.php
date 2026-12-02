<?php

declare(strict_types=1);

namespace Installer\Sql;

use Installer\Support\PathGuard;
use Installer\Support\Paths;

final class SqlVersionCatalog
{
    public function __construct(private readonly Paths $paths) {}

    /** @return list<SqlVersion> */
    public function versions(): array
    {
        $directory = $this->paths->projectRoot().DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'versions';
        if (! is_dir($directory) || is_link($directory)) {
            throw new SqlCatalogException('SQL_DIRECTORY_UNAVAILABLE', 'The trusted SQL directory is unavailable.');
        }
        $versions = [];
        foreach (new \DirectoryIterator($directory) as $file) {
            if ($file->isDot() || $file->isDir()) {
                continue;
            }
            $filename = $file->getFilename();
            if (strtolower($file->getExtension()) !== 'sql') {
                continue;
            }
            if (preg_match('/\A(\d{4})_[a-z0-9][a-z0-9_-]*\.sql\z/', $filename, $matches) !== 1 || $file->isLink()) {
                throw new SqlCatalogException('SQL_FILENAME_INVALID', 'A versioned SQL filename is invalid.');
            }
            $path = PathGuard::assertWithin($directory, $file->getPathname());
            $checksum = hash_file('sha256', $path);
            if ($checksum === false) {
                throw new SqlCatalogException('SQL_CHECKSUM_FAILED', 'A versioned SQL checksum could not be calculated.');
            }
            $version = (int) $matches[1];
            if (isset($versions[$version])) {
                throw new SqlCatalogException('SQL_VERSION_DUPLICATE', 'A versioned SQL number is duplicated.');
            }
            $versions[$version] = new SqlVersion($version, $filename, $path, $checksum);
        }
        if ($versions === []) {
            throw new SqlCatalogException('SQL_CATALOG_EMPTY', 'No versioned SQL files were found.');
        }
        ksort($versions, SORT_NUMERIC);
        $expected = 1;
        foreach (array_keys($versions) as $version) {
            if ($version !== $expected) {
                throw new SqlCatalogException('SQL_VERSION_MISSING', 'A versioned SQL number is missing or out of order.');
            }
            $expected++;
        }

        return array_values($versions);
    }

    /** @return list<array{version:int,filename:string,checksum:string}> */
    public function manifest(): array
    {
        return array_map(static fn (SqlVersion $version): array => $version->toArray(), $this->versions());
    }
}
