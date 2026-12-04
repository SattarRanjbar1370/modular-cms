<?php

declare(strict_types=1);

namespace Updater\Apply;

use Installer\Database\DatabaseConfig;
use Installer\Sql\SqlRunner;
use Installer\Sql\SqlVersionCatalog;
use PDO;
use Throwable;
use Updater\Package\VerifiedPackage;
use Updater\Path\PathValidator;

final class InstallerSchemaUpdateRunner implements SchemaUpdateRunner
{
    public function __construct(
        private readonly SqlRunner $runner,
        private readonly DatabaseConfig $config,
        private readonly string $projectRoot,
    ) {}

    public function run(PDO $pdo, VerifiedPackage $package): void
    {
        try {
            $directories = [rtrim($this->projectRoot, '\\/').DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'versions'];
            $stagedDirectory = rtrim($package->stagingPath, '\\/').DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'versions';
            if (is_dir($stagedDirectory)) {
                $directories[] = $stagedDirectory;
            }
            foreach ($package->manifest->databaseChanges() as $change) {
                $relative = PathValidator::relative($change);
                $candidate = str_starts_with($relative, 'database/versions/')
                    ? rtrim($package->stagingPath, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative)
                    : rtrim($stagedDirectory, '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, str_ends_with(strtolower($relative), '.sql') ? $relative : $relative.'.sql');
                PathValidator::assertRegularFile($candidate);
            }
            $catalog = SqlVersionCatalog::fromDirectories($directories);
            $result = $this->runner->run($pdo, $this->config, null, 5, true, $catalog);
            if (! in_array($result->status, ['applied', 'already_applied'], true)) {
                throw new UpdateApplyException('The versioned SQL runner did not complete successfully.');
            }
        } catch (UpdateApplyException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new UpdateApplyException('The versioned database update failed.', 0, $exception);
        }
    }
}
