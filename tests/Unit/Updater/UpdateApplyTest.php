<?php

namespace Tests\Unit\Updater;

use PDO;
use PHPUnit\Framework\TestCase;
use Updater\Apply\FilesystemFileApplier;
use Updater\Apply\SchemaUpdateRunner;
use Updater\Apply\UpdateApplyException;
use Updater\Apply\UpdateApplyService;
use Updater\Apply\UpdateEnvironmentPreflight;
use Updater\Apply\UpdateFileApplier;
use Updater\Apply\UpdateHealthChecker;
use Updater\Audit\NullAuditLogger;
use Updater\Backup\BackupHealthChecker;
use Updater\Backup\BackupService;
use Updater\Database\PdoDatabaseBackup;
use Updater\Database\PdoDatabaseRestorer;
use Updater\Disk\DiskSpaceChecker;
use Updater\Http\DownloadResult;
use Updater\Http\HttpResponse;
use Updater\Http\HttpTransport;
use Updater\Maintenance\MaintenanceCoordinator;
use Updater\Manifest\ReleaseManifest;
use Updater\Operation\FileOperationLock;
use Updater\Operation\FileOperationStateStore;
use Updater\Operation\OperationState;
use Updater\Package\EnvironmentPreflight;
use Updater\Package\PackageAcquisitionService;
use Updater\Package\PackageLimits;
use Updater\Package\VerifiedPackage;
use Updater\Package\ZipPackageValidator;
use Updater\Provider\ReleaseCandidate;
use Updater\Recovery\FileRecovery;
use Updater\Recovery\RecoveryService;
use Updater\Security\ArrayTrustStore;
use Updater\Security\Ed25519SignatureVerifier;
use Updater\Security\ProtectedPathPolicy;
use Updater\Security\TrustedKey;
use Updater\Version\VersionCatalog;
use ZipArchive;

final class UpdateApplyTest extends TestCase
{
    private string $root;

    private ?PDO $pdo = null;

    private string $databaseName;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DB_CONNECTION') !== 'mysql' || ! extension_loaded('pdo_mysql') || ! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('Update apply integration requires MySQL and ZIP.');
        }
        $this->databaseName = (string) (getenv('BACKUP_DB_DATABASE') ?: 'modular_cms_backup_test');
        try {
            $this->pdo = new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: '127.0.0.1', getenv('DB_PORT') ?: '3306', $this->databaseName),
                getenv('DB_USERNAME') ?: 'modular',
                getenv('DB_PASSWORD') ?: 'modular_password',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
            );
        } catch (\Throwable) {
            $this->markTestSkipped('The isolated update database is unavailable.');
        }
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-apply-'.bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
        mkdir($this->root.'/public', 0700, true);
        $this->resetDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO) {
            $this->resetDatabase();
        }
        if (isset($this->root)) {
            $this->removeTree($this->root);
        }
        parent::tearDown();
    }

    public function test_offline_verified_package_can_complete_an_update(): void
    {
        $package = $this->createPackage('<?php return "after";', '1.0.0');
        $projectRoot = $this->prepareProject('1.0.0', 10);
        $this->pdo->exec('CREATE TABLE apply_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('before')");
        [$verified, $states] = $this->acquirePackage($package, false);
        $package['verified'] = $verified;
        $package['operationId'] = $verified->operationId;
        $package['zip'] = $verified->packagePath;

        $result = $this->service($package, $projectRoot, new NoopSchemaRunner, new NoopHealthChecker, null, $states)->apply($verified, $this->pdo, $this->databaseName);

        $this->assertSame('completed', $result->status);
        $this->assertSame('<?php return "after";', file_get_contents($projectRoot.'/app/Example.php'));
    }

    public function test_online_verified_package_can_complete_an_update(): void
    {
        $package = $this->createPackage('<?php return "after";', '1.0.0');
        $projectRoot = $this->prepareProject('1.0.0', 10);
        $this->pdo->exec('CREATE TABLE apply_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('before')");
        [$verified, $states] = $this->acquirePackage($package, true);
        $package['verified'] = $verified;
        $package['operationId'] = $verified->operationId;
        $package['zip'] = $verified->packagePath;

        $result = $this->service($package, $projectRoot, new NoopSchemaRunner, new NoopHealthChecker, null, $states)->apply($verified, $this->pdo, $this->databaseName);

        $this->assertSame('completed', $result->status);
        $this->assertSame('<?php return "after";', file_get_contents($projectRoot.'/app/Example.php'));
    }

    public function test_successful_apply_preserves_database_and_app_key(): void
    {
        $package = $this->createPackage('<?php return "after";');
        $projectRoot = $this->prepareProject();
        $this->pdo->exec('CREATE TABLE apply_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('before')");
        $service = $this->service($package, $projectRoot, new NoopSchemaRunner, new NoopHealthChecker);

        $result = $service->apply($package['verified'], $this->pdo, $this->databaseName);

        $this->assertSame('completed', $result->status);
        $this->assertSame('<?php return "after";', file_get_contents($projectRoot.'/app/Example.php'));
        $this->assertSame('before', $this->pdo->query('SELECT name FROM apply_items WHERE id = 1')->fetchColumn());
        $this->assertSame('base64:unchanged', file_get_contents($projectRoot.'/.env'));
    }

    public function test_file_failure_rolls_back_files_and_database(): void
    {
        $package = $this->createPackage('<?php return "after";');
        $projectRoot = $this->prepareProject();
        $this->pdo->exec('CREATE TABLE apply_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('before')");
        $service = $this->service($package, $projectRoot, new NoopSchemaRunner, new NoopHealthChecker, new FailingFileApplier);

        $result = $service->apply($package['verified'], $this->pdo, $this->databaseName);

        $this->assertSame('rolled_back', $result->status);
        $this->assertTrue($result->rolledBack);
        $this->assertSame('<?php return "before";', file_get_contents($projectRoot.'/app/Example.php'));
        $this->assertSame('before', $this->pdo->query('SELECT name FROM apply_items WHERE id = 1')->fetchColumn());
    }

    public function test_schema_failure_rolls_back_after_database_change(): void
    {
        $package = $this->createPackage('<?php return "after";');
        $projectRoot = $this->prepareProject();
        $this->pdo->exec('CREATE TABLE apply_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('before')");
        $service = $this->service($package, $projectRoot, new FailingSchemaRunner, new NoopHealthChecker);

        $result = $service->apply($package['verified'], $this->pdo, $this->databaseName);

        $this->assertSame('rolled_back', $result->status);
        $this->assertSame('<?php return "before";', file_get_contents($projectRoot.'/app/Example.php'));
        $this->assertSame('before', $this->pdo->query('SELECT name FROM apply_items WHERE id = 1')->fetchColumn());
    }

    public function test_health_failure_rolls_back_and_keeps_operation_trace(): void
    {
        $package = $this->createPackage('<?php return "after";');
        $projectRoot = $this->prepareProject();
        $this->pdo->exec('CREATE TABLE apply_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('before')");
        $states = new FileOperationStateStore($this->root.'/state');
        $backup = $this->backup($package, $states, $projectRoot);
        $backup->create($package['verified'], $this->pdo, $this->databaseName);
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('new-user')");
        $service = $this->service($package, $projectRoot, new NoopSchemaRunner, new FailingHealthChecker, null, $states, $backup);

        $result = $service->apply($package['verified'], $this->pdo, $this->databaseName);

        $this->assertSame('rolled_back', $result->status);
        $this->assertSame('rolled_back', $states->load($package['operationId'])?->status);
        $this->assertSame('<?php return "before";', file_get_contents($projectRoot.'/app/Example.php'));
        $this->assertSame(['before', 'new-user'], $this->pdo->query('SELECT name FROM apply_items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function test_interrupted_apply_can_be_recovered_from_persisted_state(): void
    {
        $package = $this->createPackage('<?php return "after";');
        $projectRoot = $this->prepareProject();
        $this->pdo->exec('CREATE TABLE apply_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO apply_items (name) VALUES ('before')");
        $states = new FileOperationStateStore($this->root.'/state');
        $states->save(new OperationState($package['operationId'], 'offline', 'backup_pending', gmdate(DATE_ATOM), gmdate(DATE_ATOM), dirname($package['verified']->stagingPath), $package['verified']->packagePath));
        $backup = $this->backup($package, $states, $projectRoot);
        $backup->create($package['verified'], $this->pdo, $this->databaseName);
        $states->save(($states->load($package['operationId']))->withStatus('applying'));
        file_put_contents($projectRoot.'/app/Example.php', '<?php return "after";');
        $this->pdo->exec("UPDATE apply_items SET name = 'after'");
        $service = $this->service($package, $projectRoot, new NoopSchemaRunner, new NoopHealthChecker, null, $states, $backup);

        $result = $service->recoverInterrupted($package['operationId'], $this->pdo, $this->databaseName);

        $this->assertSame('rolled_back', $result->status);
        $this->assertSame('<?php return "before";', file_get_contents($projectRoot.'/app/Example.php'));
        $this->assertSame('before', $this->pdo->query('SELECT name FROM apply_items WHERE id = 1')->fetchColumn());
    }

    /** @param array{zip:string,manifest:ReleaseManifest,keyId:string,publicKey:string} $package @return array{0:VerifiedPackage,1:FileOperationStateStore} */
    private function acquirePackage(array $package, bool $online): array
    {
        $states = new FileOperationStateStore($this->root.'/acquired-'.($online ? 'online' : 'offline').'-state');
        $validator = new ZipPackageValidator(new Ed25519SignatureVerifier(new ArrayTrustStore([new TrustedKey($package['keyId'], 'ed25519', $package['publicKey'])])), new ProtectedPathPolicy, new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000));
        $service = new PackageAcquisitionService(new ApplyFakeHttpTransport($package['zip']), $validator, new UpdateNoopDisk, $states, new FileOperationLock($this->root.'/acquire-'.bin2hex(random_bytes(3)).'.lock'), new NullAuditLogger, VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), $this->root.'/acquired-staging', $this->root, '8.4.0', '8.0.35', new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000), EnvironmentPreflight::fromEvidence($package['manifest']->sourceSchemaVersion(), true, '8.0.35'));
        if ($online) {
            $candidate = new ReleaseCandidate('1', 'v0.3.0', false, null, $package['manifest'], [], 'https://objects.githubusercontent.com/release.zip', filesize($package['zip']), 'release.zip');

            return [$service->acquireOnline($candidate), $states];
        }

        return [$service->acquireOffline($package['zip']), $states];
    }

    /** @param array{verified:VerifiedPackage,operationId:string,zip:string} $package */
    private function service(array $package, string $projectRoot, SchemaUpdateRunner $schema, UpdateHealthChecker $health, ?UpdateFileApplier $files = null, ?FileOperationStateStore $states = null, ?BackupService $backup = null): UpdateApplyService
    {
        $states ??= new FileOperationStateStore($this->root.'/state-'.bin2hex(random_bytes(3)));
        $backup ??= $this->backup($package, $states, $projectRoot);
        $recovery = new RecoveryService($states, new FileOperationLock($this->root.'/recovery-'.bin2hex(random_bytes(3)).'.lock'), new NullAuditLogger, new BackupHealthChecker, new PdoDatabaseRestorer, new FileRecovery, $projectRoot, $projectRoot.'/backups-private');

        return new UpdateApplyService($states, new FileOperationLock($this->root.'/apply-'.bin2hex(random_bytes(3)).'.lock'), new NullAuditLogger, new MaintenanceCoordinator($this->root.'/maintenance-'.bin2hex(random_bytes(3)).'.lock'), $backup, $recovery, new AlwaysReadyPreflight, $files ?? new FilesystemFileApplier($projectRoot), $schema, $health);
    }

    /** @param array{verified:VerifiedPackage,operationId:string,zip:string} $package */
    private function backup(array $package, FileOperationStateStore $states, string $projectRoot): BackupService
    {
        if ($states->load($package['operationId']) === null) {
            $states->save(new OperationState($package['operationId'], 'offline', 'backup_pending', gmdate(DATE_ATOM), gmdate(DATE_ATOM), dirname($package['verified']->stagingPath), $package['verified']->packagePath));
        }
        $limits = new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000);
        $validator = new ZipPackageValidator(new Ed25519SignatureVerifier(new ArrayTrustStore([new TrustedKey($package['keyId'], 'ed25519', $package['publicKey'])])), new ProtectedPathPolicy, $limits);

        return new BackupService($states, new FileOperationLock($this->root.'/backup-'.bin2hex(random_bytes(3)).'.lock'), new NullAuditLogger, new UpdateNoopDisk, $validator, new PdoDatabaseBackup, new BackupHealthChecker, new ProtectedPathPolicy, VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), EnvironmentPreflight::fromEvidence($package['verified']->manifest->sourceSchemaVersion(), true, '8.0.35'), $projectRoot, $projectRoot.'/backups-private');
    }

    private function prepareProject(string $schemaVersion = '1.0.0', int $schemaSqlLevel = 10): string
    {
        $projectRoot = $this->root.'/project-'.bin2hex(random_bytes(3));
        mkdir($projectRoot.'/app', 0700, true);
        mkdir($projectRoot.'/public', 0700, true);
        mkdir($projectRoot.'/config', 0700, true);
        file_put_contents($projectRoot.'/app/Example.php', '<?php return "before";');
        file_put_contents($projectRoot.'/.env', 'base64:unchanged');
        file_put_contents($projectRoot.'/config/version.php', "<?php return ['product_id' => 'modular-cms', 'product_name' => 'Modular CMS', 'core' => '0.2.0-dev', 'schema' => '{$schemaVersion}', 'schema_sql_level' => {$schemaSqlLevel}, 'installer' => '3.3.0', 'updater' => '4.1.0', 'modules' => '0.2.0', 'themes' => '0.0.0'];");

        return $projectRoot;
    }

    /** @return array{verified:VerifiedPackage,operationId:string,zip:string,keyId:string,publicKey:string} */
    private function createPackage(string $content, string $schemaVersion = '1.0.0'): array
    {
        $keyPair = sodium_crypto_sign_keypair();
        $keyId = 'apply-'.bin2hex(random_bytes(3));
        $manifestData = [
            'manifest_version' => 1,
            'product_id' => 'modular-cms',
            'version' => '0.3.0',
            'compatible_source_versions' => ['>=0.2.0-dev'],
            'minimum_php' => '8.3.0',
            'minimum_updater_version' => '4.1.0',
            'required_php_extensions' => ['openssl', 'sodium', 'zip'],
            'compatible_database_versions' => ['*'],
            'source_schema_version' => $schemaVersion,
            'target_schema_version' => $schemaVersion,
            'release_date' => '2026-12-01T00:00:00+00:00',
            'changelog' => 'Apply test.',
            'files' => [['path' => 'app/Example.php', 'size' => strlen($content), 'sha256' => hash('sha256', $content)]],
            'signature' => ['algorithm' => 'ed25519', 'key_id' => $keyId, 'value' => 'placeholder'],
            'database_changes' => [],
            'deprecated_files' => [],
            'protected_paths' => [],
        ];
        $unsigned = ReleaseManifest::fromArray($manifestData);
        $manifestData['signature']['value'] = base64_encode(sodium_crypto_sign_detached($unsigned->signedBytes(), sodium_crypto_sign_secretkey($keyPair)));
        $manifest = ReleaseManifest::fromArray($manifestData);
        $operationId = bin2hex(random_bytes(16));
        $operationDirectory = $this->root.'/staging/'.$operationId;
        $staging = $operationDirectory.'/files';
        mkdir($staging.'/app', 0700, true);
        file_put_contents($staging.'/app/Example.php', $content);
        $zipPath = $operationDirectory.'/package.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', json_encode($manifestData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('app/Example.php', $content);
        $zip->close();

        return ['verified' => new VerifiedPackage($operationId, $zipPath, $staging, $manifest, (int) filesize($zipPath), strlen($content), 1), 'operationId' => $operationId, 'zip' => $zipPath, 'manifest' => $manifest, 'keyId' => $keyId, 'publicKey' => base64_encode(sodium_crypto_sign_publickey($keyPair))];
    }

    private function resetDatabase(): void
    {
        if (! $this->pdo instanceof PDO) {
            return;
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $row) {
            $table = (string) ($row[0] ?? '');
            if (preg_match('/\A[A-Za-z0-9_]+\z/', $table) === 1) {
                $this->pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', $table).'`');
            }
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function removeTree(string $path): void
    {
        if (! is_dir($path)) {
            @unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path.DIRECTORY_SEPARATOR.$entry;
            is_dir($child) && ! is_link($child) ? $this->removeTree($child) : @unlink($child);
        }
        @rmdir($path);
    }
}

final class AlwaysReadyPreflight implements UpdateEnvironmentPreflight
{
    public function assertReady(PDO $pdo, string $databaseName, ReleaseManifest $manifest): void {}
}

final class NoopSchemaRunner implements SchemaUpdateRunner
{
    public function run(PDO $pdo, VerifiedPackage $package): void {}
}

final class FailingSchemaRunner implements SchemaUpdateRunner
{
    public function run(PDO $pdo, VerifiedPackage $package): void
    {
        $pdo->exec("UPDATE apply_items SET name = 'migration-change'");
        throw new UpdateApplyException('migration failed');
    }
}

final class NoopHealthChecker implements UpdateHealthChecker
{
    public function assertHealthy(PDO $pdo, string $databaseName, VerifiedPackage $package): void {}
}

final class FailingHealthChecker implements UpdateHealthChecker
{
    public function assertHealthy(PDO $pdo, string $databaseName, VerifiedPackage $package): void
    {
        throw new UpdateApplyException('health failed');
    }
}

final class FailingFileApplier implements UpdateFileApplier
{
    public function apply(VerifiedPackage $package): void
    {
        throw new UpdateApplyException('file replacement failed');
    }
}

final class UpdateNoopDisk implements DiskSpaceChecker
{
    public function assertAvailable(string $path, int $requiredBytes): void {}
}

final class ApplyFakeHttpTransport implements HttpTransport
{
    public function __construct(private readonly string $source) {}

    public function get(string $url, int $timeoutSeconds = 10): HttpResponse
    {
        throw new \RuntimeException('HTTP metadata is not configured.');
    }

    public function download(string $url, string $destination, int $maxBytes, ?int $expectedBytes = null, int $connectTimeoutSeconds = 10, int $timeoutSeconds = 300): DownloadResult
    {
        if ($expectedBytes !== null && (int) filesize($this->source) !== $expectedBytes) {
            throw new \RuntimeException('The fake download size is invalid.');
        }
        copy($this->source, $destination);

        return new DownloadResult(200, (int) filesize($destination), [], $url);
    }
}
