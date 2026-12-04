<?php

declare(strict_types=1);

namespace Updater\Apply;

use Throwable;
use Updater\Package\VerifiedPackage;
use Updater\Path\DocumentRootResolver;
use Updater\Path\PathValidator;
use Updater\Security\ProtectedPathPolicy;

final class FilesystemFileApplier implements UpdateFileApplier
{
    public function __construct(
        private readonly string $projectRoot,
        private readonly ?string $documentRoot = null,
        private readonly ProtectedPathPolicy $protectedPaths = new ProtectedPathPolicy,
    ) {}

    public function apply(VerifiedPackage $package): void
    {
        $manifest = $package->manifest;
        $this->protectedPaths->assertManifestAllowed($manifest);
        foreach ($manifest->files() as $file) {
            $source = rtrim($package->stagingPath, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file['path']);
            PathValidator::assertRegularFile($source);
            if ((int) filesize($source) !== $file['size'] || ! hash_equals($file['sha256'], strtolower((string) hash_file('sha256', $source)))) {
                throw new UpdateApplyException('A staged update file failed integrity verification.');
            }
            $this->replace($this->target($file['path']), $source);
        }
        foreach ($manifest->deprecatedFiles() as $path) {
            $this->removeDeprecated($this->target($path));
        }
    }

    private function target(string $relative): string
    {
        $relative = PathValidator::relative($relative);
        foreach (['public/', 'public_html/'] as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                try {
                    $root = DocumentRootResolver::resolve($this->projectRoot, $this->documentRoot);
                } catch (Throwable $exception) {
                    throw new UpdateApplyException('The real document root could not be resolved.', 0, $exception);
                }

                return rtrim($root, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, substr($relative, strlen($prefix)));
            }
        }

        return rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function replace(string $target, string $source): void
    {
        PathValidator::assertNoSymlinkComponents($target);
        if (is_link($target) || (file_exists($target) && ! is_file($target))) {
            throw new UpdateApplyException('An update target is not a regular file.');
        }
        $parent = dirname($target);
        if (! is_dir($parent) && ! @mkdir($parent, 0750, true) && ! is_dir($parent)) {
            throw new UpdateApplyException('The update target directory cannot be created.');
        }
        $oldMode = is_file($target) ? ((int) (@fileperms($target) ?: 0644) & 0777) : 0644;
        $temporary = $target.'.update.'.bin2hex(random_bytes(8));
        $this->copy($source, $temporary);
        if (@rename($temporary, $target)) {
            @chmod($target, $oldMode);

            return;
        }

        $previous = $target.'.previous.'.bin2hex(random_bytes(8));
        $moved = false;
        try {
            if (is_file($target)) {
                if (! @rename($target, $previous)) {
                    throw new UpdateApplyException('The existing update target could not be staged for replacement.');
                }
                $moved = true;
            }
            if (! @rename($temporary, $target)) {
                if ($moved && ! @rename($previous, $target)) {
                    throw new UpdateApplyException('The previous update target could not be restored.');
                }
                $moved = false;
                throw new UpdateApplyException('The update file could not be committed atomically.');
            }
            @chmod($target, $oldMode);
            if ($moved) {
                if (! @unlink($previous)) {
                    throw new UpdateApplyException('The previous update target could not be removed safely.');
                }
                $moved = false;
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
            if (! $moved && is_file($previous)) {
                @unlink($previous);
            }
        }
    }

    private function removeDeprecated(string $target): void
    {
        PathValidator::assertNoSymlinkComponents($target);
        if (! file_exists($target)) {
            return;
        }
        if (is_link($target) || ! is_file($target) || ! @unlink($target)) {
            throw new UpdateApplyException('A deprecated update file could not be removed safely.');
        }
    }

    private function copy(string $source, string $target): void
    {
        $input = @fopen($source, 'rb');
        $output = @fopen($target, 'xb');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            throw new UpdateApplyException('An update file could not be opened.');
        }
        try {
            while (! feof($input)) {
                $chunk = fread($input, 8192);
                if ($chunk === false) {
                    throw new UpdateApplyException('An update file read was interrupted.');
                }
                if ($chunk !== '' && fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new UpdateApplyException('An update file write was interrupted.');
                }
            }
            if (! fflush($output)) {
                throw new UpdateApplyException('An update file could not be flushed.');
            }
            @chmod($target, 0600);
        } finally {
            fclose($input);
            fclose($output);
        }
    }
}
