<?php

declare(strict_types=1);

namespace Updater\Package;

use RuntimeException;
use Updater\Manifest\ManifestValidationException;
use Updater\Manifest\ReleaseManifest;
use Updater\Path\PathValidationException;
use Updater\Path\PathValidator;
use Updater\Security\ProtectedPathPolicy;
use Updater\Security\SignatureVerifier;

final readonly class ZipPackageValidator
{
    public function __construct(
        private SignatureVerifier $signatures,
        private ProtectedPathPolicy $protectedPaths,
        private PackageLimits $limits = new PackageLimits,
    ) {}

    public function validateAndExtract(string $zipPath, string $stagingPath): PackageInspection
    {
        PathValidator::assertRegularFile($zipPath);
        $compressedBytes = (int) @filesize($zipPath);
        if ($compressedBytes < 1 || $compressedBytes > $this->limits->maxCompressedBytes) {
            throw new PackageAcquisitionException('The package exceeds the compressed size limit.');
        }
        if (! class_exists('ZipArchive')) {
            throw new PackageAcquisitionException('ZIP validation is unavailable on this PHP installation.');
        }
        PathValidator::assertNoSymlinkComponents($stagingPath);
        if (file_exists($stagingPath)) {
            if (is_link($stagingPath) || ! is_dir($stagingPath) || count(scandir($stagingPath) ?: []) > 2) {
                throw new PackageAcquisitionException('The private staging directory is not empty or safe.');
            }
        } elseif (! @mkdir($stagingPath, 0700, true) && ! is_dir($stagingPath)) {
            throw new PackageAcquisitionException('The private staging directory cannot be created.');
        }

        $zip = new \ZipArchive;
        $opened = $zip->open($zipPath, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS);
        if ($opened !== true) {
            throw new PackageAcquisitionException('The package is not a valid ZIP archive.');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > $this->limits->maxFileCount + 1) {
                throw new PackageAcquisitionException('The package contains an invalid number of entries.');
            }
            [$files, $manifestIndex, $uncompressedBytes] = $this->inspectEntries($zip);
            $manifest = $this->readManifest($zip, $manifestIndex);
            $this->protectedPaths->assertManifestAllowed($manifest);
            $this->signatures->verify($manifest);
            $expected = [];
            foreach ($manifest->files() as $file) {
                if (PathValidator::key($file['path']) === 'manifest.json') {
                    throw new PackageAcquisitionException('The manifest cannot list itself as an update file.');
                }
                $expected[PathValidator::key($file['path'])] = $file;
            }
            if (count($expected) !== count($files) || array_diff_key($expected, $files) !== [] || array_diff_key($files, $expected) !== []) {
                throw new PackageAcquisitionException('The ZIP contents do not match the release Manifest.');
            }
            foreach ($files as $key => $entry) {
                $this->extractFile($zip, $entry['index'], $expected[$key], $stagingPath);
            }

            return new PackageInspection($manifest, $uncompressedBytes, count($files));
        } catch (ManifestValidationException|RuntimeException $exception) {
            if ($exception instanceof PackageAcquisitionException) {
                throw $exception;
            }
            throw new PackageAcquisitionException('The package validation failed.', 0, $exception);
        } finally {
            $zip->close();
        }
    }

    /** @return array{array<string, array{index: int, name: string}>, int, int} */
    private function inspectEntries(\ZipArchive $zip): array
    {
        $files = [];
        $manifestIndex = -1;
        $allFilePaths = [];
        $directories = [];
        $uncompressedBytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index);
            if (! is_array($stat) || ! is_string($stat['name'] ?? null)) {
                throw new PackageAcquisitionException('The package contains an unreadable ZIP entry.');
            }
            $name = $stat['name'];
            $isDirectory = str_ends_with($name, '/');
            if ($isDirectory && (str_contains($name, '//') || $name === '/')) {
                throw new PackageAcquisitionException('The package contains an invalid directory path.');
            }
            $path = $isDirectory ? rtrim($name, '/') : $name;
            try {
                $path = PathValidator::relative($path);
            } catch (PathValidationException $exception) {
                throw new PackageAcquisitionException('The package contains an unsafe ZIP path.', 0, $exception);
            }
            $externalAttributes = 0;
            $operatingSystem = 0;
            if ($zip->getExternalAttributesIndex($index, $operatingSystem, $externalAttributes)) {
                $mode = ($externalAttributes >> 16) & 0xF000;
                if (in_array($mode, [0xA000, 0x6000, 0x2000, 0x1000], true) || $mode !== 0 && ! in_array($mode, [0x4000, 0x8000], true)) {
                    throw new PackageAcquisitionException('The package contains a symlink or special ZIP entry.');
                }
            }
            if (((int) ($stat['flags'] ?? 0) & 0x1) !== 0) {
                throw new PackageAcquisitionException('Encrypted ZIP entries are not accepted.');
            }
            $size = (int) ($stat['size'] ?? 0);
            $compressedSize = (int) ($stat['comp_size'] ?? 0);
            if ($size < 0 || $size > $this->limits->maxSingleFileBytes || $compressedSize < 0 || ($compressedSize === 0 && $size > 0) || $compressedSize > 0 && $size > $compressedSize * $this->limits->maxCompressionRatio) {
                throw new PackageAcquisitionException('The package contains a ZIP bomb candidate.');
            }
            $uncompressedBytes += $size;
            if ($uncompressedBytes > $this->limits->maxUncompressedBytes) {
                throw new PackageAcquisitionException('The package exceeds the uncompressed size limit.');
            }
            if ($isDirectory) {
                $directoryKey = PathValidator::key($path);
                if (isset($files[$directoryKey]) || isset($directories[$directoryKey])) {
                    throw new PackageAcquisitionException('The ZIP contains a file-directory collision.');
                }
                $directories[$directoryKey] = true;

                continue;
            }
            $key = PathValidator::key($path);
            $allFilePaths[] = $path;
            if (isset($files[$key]) || isset($directories[$key])) {
                throw new PackageAcquisitionException('The ZIP contains duplicate file paths.');
            }
            $files[$key] = ['index' => $index, 'name' => $path];
            if ($key === 'manifest.json') {
                if ($manifestIndex !== -1) {
                    throw new PackageAcquisitionException('The ZIP contains duplicate manifests.');
                }
                $manifestIndex = $index;
            }
        }
        PathValidator::unique($allFilePaths);
        if ($manifestIndex === -1) {
            throw new PackageAcquisitionException('The ZIP does not contain manifest.json.');
        }
        unset($files['manifest.json']);

        return [$files, $manifestIndex, $uncompressedBytes];
    }

    private function readManifest(\ZipArchive $zip, int $index): ReleaseManifest
    {
        $stream = $zip->getStream($zip->getNameIndex($index));
        if ($stream === false) {
            throw new PackageAcquisitionException('The package Manifest cannot be read.');
        }
        $json = $this->readStream($stream, 2_000_000);
        fclose($stream);
        try {
            return ReleaseManifest::fromArray(ReleaseManifest::fromJson($json));
        } catch (ManifestValidationException $exception) {
            throw new PackageAcquisitionException('The package Manifest is invalid.', 0, $exception);
        }
    }

    /** @param array{path: string, size: int, sha256: string} $expected */
    private function extractFile(\ZipArchive $zip, int $index, array $expected, string $stagingPath): void
    {
        $target = rtrim($stagingPath, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $expected['path']);
        PathValidator::assertNoSymlinkComponents($target);
        $parent = dirname($target);
        if (! is_dir($parent) && ! @mkdir($parent, 0700, true) && ! is_dir($parent)) {
            throw new PackageAcquisitionException('The package staging directory cannot be created.');
        }
        if (is_link($target) || file_exists($target)) {
            throw new PackageAcquisitionException('The package staging path is already occupied.');
        }
        $input = $zip->getStream($zip->getNameIndex($index));
        $output = @fopen($target, 'xb');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            throw new PackageAcquisitionException('The package file cannot be staged.');
        }
        $hash = hash_init('sha256');
        $bytes = 0;
        try {
            while (! feof($input)) {
                $chunk = fread($input, 8192);
                if ($chunk === false) {
                    throw new PackageAcquisitionException('The package file stream was interrupted.');
                }
                if ($chunk === '') {
                    continue;
                }
                $bytes += strlen($chunk);
                if ($bytes > $expected['size'] || fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new PackageAcquisitionException('The staged file size is invalid.');
                }
                hash_update($hash, $chunk);
            }
            if ($bytes !== $expected['size'] || hash_final($hash) !== strtolower($expected['sha256'])) {
                throw new PackageAcquisitionException('The staged file checksum or size is invalid.');
            }
            $stat = @stat($target);
            if (is_array($stat) && isset($stat['nlink']) && (int) $stat['nlink'] > 1) {
                throw new PackageAcquisitionException('The staged file is hard-linked.');
            }
            fflush($output);
            @chmod($target, 0600);
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    private function readStream(mixed $stream, int $maxBytes): string
    {
        $body = '';
        while (! feof($stream)) {
            $chunk = fread($stream, 8192);
            if ($chunk === false) {
                throw new PackageAcquisitionException('The package stream was interrupted.');
            }
            $body .= $chunk;
            if (strlen($body) > $maxBytes) {
                throw new PackageAcquisitionException('The package Manifest is too large.');
            }
        }

        return $body;
    }
}
