<?php

declare(strict_types=1);

namespace Updater\Apply;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Installer\Database\DatabasePreflight;
use Installer\Sql\SqlVersionCatalog;
use PDO;
use Throwable;
use Updater\Package\VerifiedPackage;
use Updater\Path\PathValidator;
use Updater\Version\VersionCatalog;

final class DefaultUpdateHealthChecker implements UpdateHealthChecker
{
    public function __construct(
        private readonly string $projectRoot,
        private readonly DatabasePreflight $database,
        private readonly SqlVersionCatalog $catalog,
        private readonly bool $requireApplicationFiles = true,
    ) {}

    public function assertHealthy(PDO $pdo, string $databaseName, VerifiedPackage $package): void
    {
        try {
            if (strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'mysql' || strtolower((string) $pdo->query('SELECT DATABASE()')->fetchColumn()) !== strtolower($databaseName)) {
                throw new UpdateApplyException('The post-update database connection is unhealthy.');
            }
            if ((int) $pdo->query('SELECT 1')->fetchColumn() !== 1) {
                throw new UpdateApplyException('The post-update database health check failed.');
            }
            $inspection = $this->database->inspect($pdo);
            if ($inspection->missingStructure !== []) {
                throw new UpdateApplyException('The post-update CMS schema is unhealthy.');
            }
            $version = VersionCatalog::fromProjectRoot($this->projectRoot);
            if ($version->productId() !== $package->manifest->productId() || $version->version('core')->value !== $package->manifest->version()->value || $version->version('schema')->value !== $package->manifest->targetSchemaVersion()) {
                throw new UpdateApplyException('The canonical post-update version is inconsistent.');
            }
            $directories = [rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'versions'];
            $staged = rtrim($package->stagingPath, '\\/').DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'versions';
            if (is_dir($staged)) {
                $directories[] = $staged;
            }
            $catalog = SqlVersionCatalog::fromDirectories($directories);
            $history = [];
            foreach ($inspection->history as $row) {
                $history[(int) ($row['version'] ?? 0)] = $row;
            }
            foreach ($catalog->versions() as $sql) {
                $row = $history[$sql->version] ?? null;
                if (! is_array($row) || ($row['status'] ?? '') !== 'applied' || (string) ($row['filename'] ?? '') !== $sql->filename || ! hash_equals($sql->checksum, (string) ($row['checksum'] ?? ''))) {
                    throw new UpdateApplyException('The post-update SQL history is incomplete.');
                }
            }
            if (count($history) !== count($catalog->versions())) {
                throw new UpdateApplyException('The post-update SQL history contains unknown or extra records.');
            }
            if ($this->requireApplicationFiles) {
                $this->assertApplicationBoots();
            }
        } catch (UpdateApplyException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new UpdateApplyException('The post-update health check failed.', 0, $exception);
        }
    }

    private function assertApplicationBoots(): void
    {
        $autoload = rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
        $bootstrap = rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
        PathValidator::assertRegularFile($autoload);
        PathValidator::assertRegularFile($bootstrap);
        try {
            require_once $autoload;
            $application = require $bootstrap;
            if (! $application instanceof Application) {
                throw new UpdateApplyException('The Laravel application bootstrap returned an invalid application.');
            }
            $application->make(Kernel::class)->bootstrap();
        } catch (UpdateApplyException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new UpdateApplyException('The Laravel application could not boot after the update.', 0, $exception);
        }
    }
}
