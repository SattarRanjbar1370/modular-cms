<?php

declare(strict_types=1);

namespace Updater\Package;

use Throwable;
use Updater\Audit\AuditLogger;
use Updater\Disk\DiskSpaceChecker;
use Updater\Disk\DiskSpaceException;
use Updater\Http\DownloadException;
use Updater\Http\HttpTransport;
use Updater\Operation\OperationBusyException;
use Updater\Operation\OperationLock;
use Updater\Operation\OperationState;
use Updater\Operation\OperationStateStore;
use Updater\Path\DocumentRootResolver;
use Updater\Path\PathValidator;
use Updater\Provider\ReleaseCandidate;
use Updater\State\UpdateStateMachine;
use Updater\Version\VersionCatalog;

final readonly class PackageAcquisitionService
{
    public function __construct(
        private HttpTransport $transport,
        private ZipPackageValidator $validator,
        private DiskSpaceChecker $disk,
        private OperationStateStore $states,
        private OperationLock $lock,
        private AuditLogger $audit,
        private VersionCatalog $installed,
        private string $stagingRoot,
        private string $projectRoot,
        private string $phpVersion = PHP_VERSION,
        private ?string $databaseVersion = null,
        private PackageLimits $limits = new PackageLimits,
        private ?EnvironmentPreflight $environmentPreflight = null,
        private ?string $documentRoot = null,
    ) {}

    public function acquireOnline(ReleaseCandidate $candidate): VerifiedPackage
    {
        if (! $candidate->tagMatchesManifest() || $candidate->packageUrl === null || $candidate->packageUrl === '') {
            throw new PackageAcquisitionException('The release candidate has no trustworthy package asset.');
        }
        $this->assertPrivateStagingRoot();
        $this->lock->acquire();
        $state = null;
        $operationDirectory = null;
        try {
            $operationId = bin2hex(random_bytes(16));
            $operationDirectory = $this->prepareOperationDirectory($operationId);
            $state = $this->newState($operationId, 'online', 'update_available', $operationDirectory);
            $machine = new UpdateStateMachine('update_available');
            $this->transition($state, $machine, 'downloading');
            $packagePath = $operationDirectory.DIRECTORY_SEPARATOR.'package.zip.part';
            $state = $state->withPackagePath($packagePath);
            $this->states->save($state);
            $expectedBytes = $candidate->packageSize;
            if ($expectedBytes !== null && ($expectedBytes < 1 || $expectedBytes > $this->limits->maxCompressedBytes)) {
                throw new PackageAcquisitionException('The release package exceeds the configured size limit.');
            }
            $this->disk->assertAvailable($operationDirectory, ($expectedBytes ?? $this->limits->maxCompressedBytes) + $this->limits->maxUncompressedBytes);
            $this->transport->download($candidate->packageUrl, $packagePath, $this->limits->maxCompressedBytes, $expectedBytes);
            $finalPackagePath = $operationDirectory.DIRECTORY_SEPARATOR.'package.zip';
            if (! @rename($packagePath, $finalPackagePath)) {
                throw new PackageAcquisitionException('The downloaded package could not be committed to private staging.');
            }
            $state = $state->withPackagePath($finalPackagePath);
            $this->transition($state, $machine, 'verifying');

            return $this->verifyAndComplete($state, $machine, $finalPackagePath, $operationDirectory);
        } catch (Throwable $exception) {
            $this->fail($state, $operationDirectory, $exception);
            throw $exception instanceof PackageAcquisitionException ? $exception : new PackageAcquisitionException('The online package acquisition failed.', 0, $exception);
        } finally {
            $this->lock->release();
        }
    }

    public function acquireOffline(string $sourcePath): VerifiedPackage
    {
        PathValidator::assertPrivateFile($sourcePath, $this->projectRoot);
        $sourceSize = (int) @filesize($sourcePath);
        if ($sourceSize < 1 || $sourceSize > $this->limits->maxCompressedBytes) {
            throw new PackageAcquisitionException('The uploaded package exceeds the compressed size limit.');
        }
        $this->assertPrivateStagingRoot();
        $this->lock->acquire();
        $state = null;
        $operationDirectory = null;
        try {
            $operationId = bin2hex(random_bytes(16));
            $operationDirectory = $this->prepareOperationDirectory($operationId);
            $state = $this->newState($operationId, 'offline', 'idle', $operationDirectory);
            $machine = new UpdateStateMachine('idle');
            $this->transition($state, $machine, 'receiving_upload');
            $packagePath = $operationDirectory.DIRECTORY_SEPARATOR.'package.zip.part';
            $state = $state->withPackagePath($packagePath);
            $this->states->save($state);
            $this->disk->assertAvailable($operationDirectory, $sourceSize + $this->limits->maxUncompressedBytes);
            $this->copyPrivateSource($sourcePath, $packagePath, $this->limits->maxCompressedBytes);
            $finalPackagePath = $operationDirectory.DIRECTORY_SEPARATOR.'package.zip';
            if (! @rename($packagePath, $finalPackagePath)) {
                throw new PackageAcquisitionException('The uploaded package could not be committed to private staging.');
            }
            $state = $state->withPackagePath($finalPackagePath);
            $this->transition($state, $machine, 'verifying');

            return $this->verifyAndComplete($state, $machine, $finalPackagePath, $operationDirectory);
        } catch (Throwable $exception) {
            $this->fail($state, $operationDirectory, $exception);
            throw $exception instanceof PackageAcquisitionException ? $exception : new PackageAcquisitionException('The offline package acquisition failed.', 0, $exception);
        } finally {
            $this->lock->release();
        }
    }

    public function recoverInterrupted(string $operationId): OperationState
    {
        $state = $this->states->load($operationId);
        if ($state === null) {
            throw new PackageAcquisitionException('The updater operation does not exist.');
        }
        $this->lock->acquire();
        try {
            if (! in_array($state->status, ['receiving_upload', 'downloading', 'verifying'], true)) {
                return $state;
            }
            $this->removeOperationDirectory($state->stagingPath);
            $state = $state->withStatus('failed', 'interrupted_operation');
            $this->states->save($state);
            $this->audit->record('updater.package_recovered', ['operation_id' => $state->id, 'result' => 'failed']);

            return $state;
        } finally {
            $this->lock->release();
        }
    }

    public function cleanupFailed(string $operationId): void
    {
        $state = $this->states->load($operationId);
        if ($state === null || $state->status !== 'failed') {
            throw new PackageAcquisitionException('Only failed updater operations can be cleaned.');
        }
        $this->lock->acquire();
        try {
            $this->removeOperationDirectory($state->stagingPath);
            $this->states->clear($operationId);
            $this->audit->record('updater.package_cleaned', ['operation_id' => $operationId]);
        } finally {
            $this->lock->release();
        }
    }

    private function verifyAndComplete(OperationState $state, UpdateStateMachine $machine, string $packagePath, string $operationDirectory): VerifiedPackage
    {
        $filesPath = $operationDirectory.DIRECTORY_SEPARATOR.'files';
        $inspection = $this->validator->validateAndExtract($packagePath, $filesPath);
        if ($this->databaseVersion === null || $this->environmentPreflight === null) {
            throw new PackageAcquisitionException('Database version and trusted SQL history preflight are required.');
        }
        $this->environmentPreflight->assertCompatible($inspection->manifest);
        if (! $inspection->manifest->isCompatibleWith($this->installed, $this->phpVersion, $this->databaseVersion)) {
            throw new PackageAcquisitionException('The release package is incompatible with the installed CMS.');
        }
        $this->transition($state, $machine, 'backup_pending');
        $this->audit->record('updater.package_verified', [
            'operation_id' => $state->id,
            'mode' => $state->mode,
            'version' => $inspection->manifest->version()->value,
            'file_count' => $inspection->fileCount,
            'status' => 'backup_pending',
        ]);

        return new VerifiedPackage($state->id, $packagePath, $filesPath, $inspection->manifest, (int) filesize($packagePath), $inspection->uncompressedBytes, $inspection->fileCount);
    }

    private function newState(string $operationId, string $mode, string $status, string $operationDirectory): OperationState
    {
        $state = new OperationState($operationId, $mode, $status, gmdate(DATE_ATOM), gmdate(DATE_ATOM), $operationDirectory);
        $this->states->save($state);

        return $state;
    }

    private function transition(OperationState &$state, UpdateStateMachine $machine, string $status): void
    {
        $machine->transition($status);
        $state = $state->withStatus($status);
        $this->states->save($state);
    }

    private function prepareOperationDirectory(string $operationId): string
    {
        $directory = rtrim($this->stagingRoot, '\\/').DIRECTORY_SEPARATOR.$operationId;
        PathValidator::assertNoSymlinkComponents($directory);
        if (! @mkdir($directory, 0700, true) || ! is_dir($directory)) {
            throw new PackageAcquisitionException('The private staging directory cannot be created.');
        }

        return $directory;
    }

    private function assertPrivateStagingRoot(): void
    {
        PathValidator::assertNoSymlinkComponents($this->stagingRoot);
        try {
            DocumentRootResolver::assertOutside($this->projectRoot, $this->stagingRoot, $this->documentRoot);
        } catch (\RuntimeException|\InvalidArgumentException $exception) {
            throw new PackageAcquisitionException('Updater staging must be outside the public document root.', 0, $exception);
        }
        if (! is_dir($this->stagingRoot) && ! @mkdir($this->stagingRoot, 0700, true) && ! is_dir($this->stagingRoot)) {
            throw new PackageAcquisitionException('The private updater staging root cannot be created.');
        }
    }

    private function copyPrivateSource(string $sourcePath, string $destination, int $maxBytes): void
    {
        $input = @fopen($sourcePath, 'rb');
        $output = @fopen($destination, 'xb');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
            throw new PackageAcquisitionException('The uploaded package cannot be copied to private staging.');
        }
        $bytes = 0;
        try {
            while (! feof($input)) {
                $chunk = fread($input, 8192);
                if ($chunk === false) {
                    throw new PackageAcquisitionException('The uploaded package read was interrupted.');
                }
                if ($chunk === '') {
                    continue;
                }
                $bytes += strlen($chunk);
                if ($bytes > $maxBytes || fwrite($output, $chunk) !== strlen($chunk)) {
                    throw new PackageAcquisitionException('The uploaded package exceeds the configured limit.');
                }
            }
            fflush($output);
            @chmod($destination, 0600);
        } finally {
            fclose($input);
            fclose($output);
            if ($bytes < 1 || $bytes > $maxBytes) {
                @unlink($destination);
            }
        }
    }

    private function fail(?OperationState $state, ?string $operationDirectory, Throwable $exception): void
    {
        if ($state === null) {
            return;
        }
        try {
            if ($operationDirectory !== null) {
                $this->removeOperationDirectory($operationDirectory);
            }
            $failed = $state->withStatus('failed', $this->errorCode($exception));
            $this->states->save($failed);
            $this->audit->record('updater.package_failed', ['operation_id' => $state->id, 'mode' => $state->mode, 'reason' => $failed->errorCode]);
        } catch (Throwable) {
            // The original failure must not be replaced by a cleanup error.
        }
    }

    private function errorCode(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof DiskSpaceException => 'disk_space',
            $exception instanceof OperationBusyException => 'busy',
            $exception instanceof DownloadException => 'download',
            $exception instanceof PackageAcquisitionException => 'package_validation',
            default => 'acquisition_failed',
        };
    }

    private function removeOperationDirectory(string $directory): void
    {
        if (! is_dir($directory) || is_link($directory)) {
            return;
        }
        $root = realpath($this->stagingRoot);
        $target = realpath($directory);
        if ($root === false || $target === false || ! PathValidator::within($root, $target) || $target === $root) {
            throw new PackageAcquisitionException('The updater cleanup path is invalid.');
        }
        foreach (scandir($target) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $target.DIRECTORY_SEPARATOR.$entry;
            if (is_link($child)) {
                throw new PackageAcquisitionException('The updater cleanup encountered a symlink.');
            }
            if (is_dir($child)) {
                $this->removeOperationDirectory($child);
            } elseif (is_file($child) && ! @unlink($child)) {
                throw new PackageAcquisitionException('The updater cleanup could not remove a temporary file.');
            }
        }
        @rmdir($target);
    }
}
