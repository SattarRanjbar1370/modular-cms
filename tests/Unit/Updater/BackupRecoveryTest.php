<?php

namespace Tests\Unit\Updater;

use PDO;
use PHPUnit\Framework\TestCase;
use Updater\Audit\NullAuditLogger;
use Updater\Backup\BackupException;
use Updater\Backup\BackupHealthChecker;
use Updater\Backup\BackupManifest;
use Updater\Backup\BackupService;
use Updater\Database\PdoDatabaseBackup;
use Updater\Database\PdoDatabaseRestorer;
use Updater\Database\SqlStatementParser;
use Updater\Disk\DiskSpaceChecker;
use Updater\Disk\DiskSpaceException;
use Updater\Maintenance\MaintenanceCoordinator;
use Updater\Maintenance\MaintenanceException;
use Updater\Manifest\ReleaseManifest;
use Updater\Operation\FileOperationLock;
use Updater\Operation\FileOperationStateStore;
use Updater\Operation\OperationBusyException;
use Updater\Operation\OperationState;
use Updater\Package\EnvironmentPreflight;
use Updater\Package\PackageLimits;
use Updater\Package\VerifiedPackage;
use Updater\Package\ZipPackageValidator;
use Updater\Recovery\FileRecovery;
use Updater\Recovery\RecoveryException;
use Updater\Recovery\RecoveryService;
use Updater\Security\ArrayTrustStore;
use Updater\Security\Ed25519SignatureVerifier;
use Updater\Security\ProtectedPathPolicy;
use Updater\Security\TrustedKey;
use Updater\Version\VersionCatalog;
use ZipArchive;

final class BackupRecoveryTest extends TestCase
{
    private string $root;

    private ?PDO $pdo = null;

    private string $databaseName;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DB_CONNECTION') !== 'mysql' || ! extension_loaded('pdo_mysql') || ! class_exists(ZipArchive::class)) {
            $this->markTestSkipped('Backup and recovery integration requires MySQL and ZIP.');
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
            $this->markTestSkipped('The isolated backup database is unavailable.');
        }
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-backup-'.bin2hex(random_bytes(6));
        mkdir($this->root, 0700, true);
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

    public function test_pdo_backup_and_recovery_preserve_database_and_files(): void
    {
        $this->pdo->exec('CREATE TABLE backup_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO backup_items (name) VALUES ('before')");
        $databasePath = $this->root.'/database.sql';
        $result = (new PdoDatabaseBackup)->create($this->pdo, $databasePath, $this->databaseName);
        $this->assertSame(1, $result['table_count']);
        $this->assertSame(1, $result['row_count']);
        $this->assertFileExists($databasePath);

        $this->pdo->exec("UPDATE backup_items SET name = 'after'");
        (new PdoDatabaseRestorer)->restore($this->pdo, $databasePath, $this->databaseName);
        $this->assertSame('before', $this->pdo->query('SELECT name FROM backup_items WHERE id = 1')->fetchColumn());
    }

    public function test_pdo_backup_and_recovery_preserve_relations_null_unicode_and_binary_values(): void
    {
        $this->pdo->exec('CREATE TABLE backup_parents (id INT UNSIGNED NOT NULL, label VARCHAR(100) CHARACTER SET utf8mb4 NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec('CREATE TABLE backup_children (id INT UNSIGNED NOT NULL, parent_id INT UNSIGNED NOT NULL, note TEXT CHARACTER SET utf8mb4 NULL, payload VARBINARY(32) NOT NULL, PRIMARY KEY (id), CONSTRAINT backup_children_parent FOREIGN KEY (parent_id) REFERENCES backup_parents (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->prepare('INSERT INTO backup_parents (id, label) VALUES (1, :label)')->execute(['label' => 'سایت آزمایشی']);
        $this->pdo->prepare('INSERT INTO backup_children (id, parent_id, note, payload) VALUES (1, 1, NULL, :payload)')->execute(['payload' => "\x00\xFF\x10binary"]);
        $databasePath = $this->root.'/relations.sql';
        (new PdoDatabaseBackup)->create($this->pdo, $databasePath, $this->databaseName);

        $this->pdo->exec('DELETE FROM backup_children');
        $this->pdo->exec('DELETE FROM backup_parents');
        (new PdoDatabaseRestorer)->restore($this->pdo, $databasePath, $this->databaseName);

        $row = $this->pdo->query('SELECT p.label, c.note, HEX(c.payload) AS payload FROM backup_parents p JOIN backup_children c ON c.parent_id = p.id')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('سایت آزمایشی', $row['label']);
        $this->assertNull($row['note']);
        $this->assertSame('00FF1062696E617279', $row['payload']);
    }

    public function test_maintenance_mode_blocks_cooperating_file_writes_until_backup_finishes(): void
    {
        $coordinator = new MaintenanceCoordinator($this->root.'/maintenance/maintenance.lock');
        $lease = $coordinator->beginBackup($this->pdo, $this->databaseName, bin2hex(random_bytes(16)));
        $this->assertFileExists($this->root.'/maintenance/maintenance.json');
        try {
            $blocked = false;
            try {
                $coordinator->beginWrite();
            } catch (MaintenanceException) {
                $blocked = true;
            }
            $this->assertTrue($blocked);
        } finally {
            $lease->release();
        }
        $writeLease = $coordinator->beginWrite();
        $writeLease->release();
        $this->assertFileDoesNotExist($this->root.'/maintenance/maintenance.json');
    }

    public function test_file_recovery_restores_deleted_files_removes_new_files_and_supports_external_public_html(): void
    {
        $projectRoot = $this->root.'/private-project';
        $documentRoot = $this->root.'/public_html';
        $backupPath = $this->root.'/manual-backup';
        mkdir($projectRoot.'/app', 0700, true);
        mkdir($documentRoot.'/uploads', 0700, true);
        mkdir($backupPath.'/files/app', 0700, true);
        mkdir($backupPath.'/files/__document_root__/uploads', 0700, true);
        $old = '<?php return "old";';
        $public = 'تصویر';
        file_put_contents($backupPath.'/files/app/Old.php', $old);
        file_put_contents($backupPath.'/files/__document_root__/uploads/banner.txt', $public);
        file_put_contents($projectRoot.'/app/New.php', '<?php return "new";');
        file_put_contents($documentRoot.'/uploads/banner.txt', 'changed');
        $manifest = BackupManifest::fromArray([
            'format_version' => 1,
            'product_id' => 'modular-cms',
            'core_version' => '0.5.0',
            'schema_version' => '0.5.0',
            'operation_id' => bin2hex(random_bytes(16)),
            'created_at' => gmdate(DATE_ATOM),
            'files' => [
                ['path' => 'app/Old.php', 'size' => strlen($old), 'sha256' => hash('sha256', $old), 'mode' => 0600],
                ['path' => 'uploads/banner.txt', 'size' => strlen($public), 'sha256' => hash('sha256', $public), 'mode' => 0600, 'root' => 'document_root'],
            ],
            'removable_files' => [['path' => 'app/New.php', 'size' => strlen('<?php return "new";'), 'sha256' => hash('sha256', '<?php return "new";')]],
            'database' => ['file' => 'database.sql', 'size' => 1, 'sha256' => hash('sha256', 'x'), 'database_id_hash' => hash('sha256', $this->databaseName), 'table_count' => 0, 'row_count' => 0],
            'protected_paths' => [],
        ]);
        (new FileRecovery)->restore($manifest, $backupPath, $projectRoot, $documentRoot);

        $this->assertSame($old, file_get_contents($projectRoot.'/app/Old.php'));
        $this->assertSame($public, file_get_contents($documentRoot.'/uploads/banner.txt'));
        $this->assertFileDoesNotExist($projectRoot.'/app/New.php');
    }

    public function test_sql_restore_parser_yields_statements_incrementally(): void
    {
        $source = $this->root.'/stream.sql';
        $output = fopen($source, 'wb');
        fwrite($output, "-- Modular CMS PDO backup format 1\n");
        for ($index = 0; $index < 2000; $index++) {
            fwrite($output, 'INSERT INTO `stream_items` (`id`, `value`) VALUES ('.($index + 1).', \'value;'.$index.'\');'."\n");
        }
        fclose($output);
        $input = fopen($source, 'rb');
        $count = 0;
        foreach (SqlStatementParser::stream($input) as $statement) {
            $count++;
            $this->assertStringContainsString('INSERT INTO', $statement);
        }
        fclose($input);
        $this->assertSame(2000, $count);
    }

    public function test_backup_service_moves_to_ready_only_after_health_and_recovery_restores_files(): void
    {
        $package = $this->createPackage();
        $projectRoot = $this->root.'/project';
        mkdir($projectRoot.'/public', 0700, true);
        mkdir($projectRoot.'/app', 0700, true);
        file_put_contents($projectRoot.'/app/Example.php', '<?php return "before";');
        $this->pdo->exec('CREATE TABLE backup_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO backup_items (name) VALUES ('before')");
        $backupRoot = $projectRoot.'/backups-private';
        $stateStore = new FileOperationStateStore($this->root.'/state');
        $state = new OperationState($package['operationId'], 'offline', 'backup_pending', gmdate(DATE_ATOM), gmdate(DATE_ATOM), $package['stagingPath'], $package['zip']);
        $stateStore->save($state);
        $catalog = VersionCatalog::fromProjectRoot(dirname(__DIR__, 3));
        $limits = new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000);
        $validator = new ZipPackageValidator(new Ed25519SignatureVerifier(new ArrayTrustStore([new TrustedKey($package['keyId'], 'ed25519', $package['publicKey'])])), new ProtectedPathPolicy, $limits);
        $backup = new BackupService($stateStore, new FileOperationLock($this->root.'/operation.lock'), new NullAuditLogger, new NoopBackupDisk, $validator, new PdoDatabaseBackup, new BackupHealthChecker, new ProtectedPathPolicy, $catalog, EnvironmentPreflight::fromEvidence('0.5.0', true, '8.0.35'), $projectRoot, $backupRoot);
        $artifact = $backup->create(new VerifiedPackage($package['operationId'], $package['zip'], $package['stagingPath'], $package['manifest'], filesize($package['zip']), 100, 1), $this->pdo, $this->databaseName);
        $this->assertSame('ready', $stateStore->load($package['operationId'])?->status);
        $this->assertDirectoryExists($artifact->path);

        $this->pdo->exec("UPDATE backup_items SET name = 'restore-me'");
        $this->pdo->exec('CREATE TABLE post_backup_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $this->pdo->exec("INSERT INTO post_backup_items (name) VALUES ('must-disappear')");
        file_put_contents($projectRoot.'/app/Example.php', '<?php return "changed";');
        $recovery = new RecoveryService($stateStore, new FileOperationLock($this->root.'/operation.lock'), new NullAuditLogger, new BackupHealthChecker, new PdoDatabaseRestorer, new FileRecovery, $projectRoot, $backupRoot);
        $result = $recovery->restore($package['operationId'], $this->pdo, $this->databaseName);

        $this->assertSame('rolled_back', $result->status);
        $this->assertSame('<?php return "before";', file_get_contents($projectRoot.'/app/Example.php'));
        $this->assertSame('before', $this->pdo->query('SELECT name FROM backup_items WHERE id = 1')->fetchColumn());
        $this->assertFalse($this->tableExists('post_backup_items'));

        $stateStore->save(($stateStore->load($package['operationId']))->withStatus('recovery_required', 'recovery_failed'));
        file_put_contents($projectRoot.'/app/Example.php', '<?php return "retry";');
        $this->pdo->exec("UPDATE backup_items SET name = 'retry'");
        $retry = $recovery->restore($package['operationId'], $this->pdo, $this->databaseName);
        $this->assertSame('rolled_back', $retry->status);
        $this->assertSame('<?php return "before";', file_get_contents($projectRoot.'/app/Example.php'));
        $this->assertSame('before', $this->pdo->query('SELECT name FROM backup_items WHERE id = 1')->fetchColumn());
    }

    public function test_unsupported_database_views_are_rejected_before_backup_file_creation(): void
    {
        $this->pdo->exec('CREATE TABLE backup_view_source (id INT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB');
        $this->pdo->exec('CREATE VIEW backup_view AS SELECT id FROM backup_view_source');
        $destination = $this->root.'/unsupported.sql';
        $rejected = false;
        try {
            (new PdoDatabaseBackup)->create($this->pdo, $destination, $this->databaseName);
        } catch (BackupException) {
            $rejected = true;
        } finally {
            $this->pdo->exec('DROP VIEW IF EXISTS backup_view');
        }
        $this->assertTrue($rejected);
        $this->assertFileDoesNotExist($destination);
    }

    public function test_backup_failure_is_persisted_as_recovery_required(): void
    {
        $package = $this->createPackage();
        $stateStore = new FileOperationStateStore($this->root.'/state');
        $stateStore->save(new OperationState($package['operationId'], 'offline', 'backup_pending', gmdate(DATE_ATOM), gmdate(DATE_ATOM), $package['stagingPath'], $package['zip']));
        $this->expectException(BackupException::class);
        try {
            $catalog = VersionCatalog::fromProjectRoot(dirname(__DIR__, 3));
            $limits = new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000);
            $validator = new ZipPackageValidator(new Ed25519SignatureVerifier(new ArrayTrustStore([new TrustedKey($package['keyId'], 'ed25519', $package['publicKey'])])), new ProtectedPathPolicy, $limits);
            $backup = new BackupService($stateStore, new FileOperationLock($this->root.'/operation.lock'), new NullAuditLogger, new FailingBackupDisk, $validator, new PdoDatabaseBackup, new BackupHealthChecker, new ProtectedPathPolicy, $catalog, EnvironmentPreflight::fromEvidence('0.5.0', true, '8.0.35'), dirname(__DIR__, 3), $this->root.'/backup-root');
            $backup->create(new VerifiedPackage($package['operationId'], $package['zip'], $package['stagingPath'], $package['manifest'], filesize($package['zip']), 100, 1), $this->pdo, $this->databaseName);
        } finally {
            $this->assertSame('recovery_required', $stateStore->load($package['operationId'])?->status);
        }
    }

    public function test_tampered_backup_is_rejected_before_database_or_file_restore(): void
    {
        $package = $this->createPackage();
        $projectRoot = $this->root.'/tampered-project';
        mkdir($projectRoot.'/public', 0700, true);
        mkdir($projectRoot.'/app', 0700, true);
        file_put_contents($projectRoot.'/app/Example.php', '<?php return "before";');
        $backupRoot = $projectRoot.'/backups-private';
        $stateStore = new FileOperationStateStore($this->root.'/tampered-state');
        $stateStore->save(new OperationState($package['operationId'], 'offline', 'backup_pending', gmdate(DATE_ATOM), gmdate(DATE_ATOM), $package['stagingPath'], $package['zip']));
        $artifact = $this->backupService($package, $stateStore, $projectRoot, $backupRoot)->create($this->verifiedPackage($package), $this->pdo, $this->databaseName);
        file_put_contents($artifact->path.'/database.sql', "-- tampered\n");

        $recovery = new RecoveryService($stateStore, new FileOperationLock($this->root.'/tampered-operation.lock'), new NullAuditLogger, new BackupHealthChecker, new PdoDatabaseRestorer, new FileRecovery, $projectRoot, $backupRoot);
        $this->expectException(RecoveryException::class);
        try {
            $recovery->restore($package['operationId'], $this->pdo, $this->databaseName);
        } finally {
            $this->assertSame('ready', $stateStore->load($package['operationId'])?->status);
        }
    }

    public function test_interrupted_partial_backup_is_not_promoted_to_ready(): void
    {
        $package = $this->createPackage();
        $projectRoot = $this->root.'/interrupted-project';
        $backupRoot = $projectRoot.'/backups-private';
        $partial = $backupRoot.'/'.$package['operationId'];
        mkdir($partial, 0700, true);
        file_put_contents($partial.'/manifest.json', '{}');
        $stateStore = new FileOperationStateStore($this->root.'/interrupted-state');
        $stateStore->save(new OperationState($package['operationId'], 'offline', 'backup_pending', gmdate(DATE_ATOM), gmdate(DATE_ATOM), $package['stagingPath'], $package['zip'], null, $partial));

        $state = $this->backupService($package, $stateStore, $projectRoot, $backupRoot)->recoverInterrupted($package['operationId']);

        $this->assertSame('recovery_required', $state->status);
        $this->assertFalse(is_dir($partial));
    }

    public function test_concurrent_backup_is_rejected_by_operation_lock(): void
    {
        $package = $this->createPackage();
        $projectRoot = $this->root.'/locked-project';
        mkdir($projectRoot.'/public', 0700, true);
        $backupRoot = $projectRoot.'/backups-private';
        $stateStore = new FileOperationStateStore($this->root.'/locked-state');
        $stateStore->save(new OperationState($package['operationId'], 'offline', 'backup_pending', gmdate(DATE_ATOM), gmdate(DATE_ATOM), $package['stagingPath'], $package['zip']));
        $lockPath = $this->root.'/locked-operation.lock';
        $lock = new FileOperationLock($lockPath);
        $lock->acquire();
        try {
            $this->expectException(OperationBusyException::class);
            $this->backupService($package, $stateStore, $projectRoot, $backupRoot, null, new FileOperationLock($lockPath))->create($this->verifiedPackage($package), $this->pdo, $this->databaseName);
        } finally {
            $lock->release();
        }
    }

    /** @param array{zip:string,manifest:ReleaseManifest,keyId:string,publicKey:string,operationId:string,stagingPath:string} $package */
    private function backupService(array $package, FileOperationStateStore $stateStore, string $projectRoot, string $backupRoot, ?DiskSpaceChecker $disk = null, ?FileOperationLock $lock = null): BackupService
    {
        $limits = new PackageLimits(10_000_000, 20_000_000, 100, 5_000_000);
        $validator = new ZipPackageValidator(new Ed25519SignatureVerifier(new ArrayTrustStore([new TrustedKey($package['keyId'], 'ed25519', $package['publicKey'])])), new ProtectedPathPolicy, $limits);

        return new BackupService($stateStore, $lock ?? new FileOperationLock($this->root.'/'.bin2hex(random_bytes(6)).'-operation.lock'), new NullAuditLogger, $disk ?? new NoopBackupDisk, $validator, new PdoDatabaseBackup, new BackupHealthChecker, new ProtectedPathPolicy, VersionCatalog::fromProjectRoot(dirname(__DIR__, 3)), EnvironmentPreflight::fromEvidence('0.5.0', true, '8.0.35'), $projectRoot, $backupRoot);
    }

    /** @param array{zip:string,manifest:ReleaseManifest,keyId:string,publicKey:string,operationId:string,stagingPath:string} $package */
    private function verifiedPackage(array $package): VerifiedPackage
    {
        return new VerifiedPackage($package['operationId'], $package['zip'], $package['stagingPath'], $package['manifest'], (int) filesize($package['zip']), 100, 1);
    }

    /** @return array{zip:string,manifest:ReleaseManifest,keyId:string,publicKey:string,operationId:string,stagingPath:string} */
    private function createPackage(): array
    {
        $content = '<?php return "before";';
        $keyPair = sodium_crypto_sign_keypair();
        $keyId = 'backup-'.bin2hex(random_bytes(3));
        $manifestData = [
            'manifest_version' => 1,
            'product_id' => 'modular-cms',
            'version' => '0.3.0',
            'compatible_source_versions' => ['>=0.2.0-dev'],
            'minimum_php' => '8.3.0',
            'minimum_updater_version' => '4.1.0',
            'required_php_extensions' => ['openssl', 'sodium', 'zip'],
            'compatible_database_versions' => ['*'],
            'source_schema_version' => '0.5.0',
            'target_schema_version' => '0.6.0',
            'release_date' => '2026-12-01T00:00:00+00:00',
            'changelog' => 'Backup test.',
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
        mkdir($staging, 0700, true);
        $zipPath = $operationDirectory.'/package.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('manifest.json', json_encode($manifestData, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('app/Example.php', $content);
        $zip->close();

        return ['zip' => $zipPath, 'manifest' => $manifest, 'keyId' => $keyId, 'publicKey' => base64_encode(sodium_crypto_sign_publickey($keyPair)), 'operationId' => $operationId, 'stagingPath' => $staging];
    }

    private function resetDatabase(): void
    {
        if (! $this->pdo instanceof PDO) {
            return;
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($this->pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_NUM) as $row) {
            $table = (string) ($row[0] ?? '');
            if (preg_match('/\A[A-Za-z0-9_]+\z/', $table) === 1) {
                $this->pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', $table).'`');
            }
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name');
        $statement->execute(['table_name' => $table]);

        return (int) $statement->fetchColumn() > 0;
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

final class NoopBackupDisk implements DiskSpaceChecker
{
    public function assertAvailable(string $path, int $requiredBytes): void {}
}

final class FailingBackupDisk implements DiskSpaceChecker
{
    public function assertAvailable(string $path, int $requiredBytes): void
    {
        throw new DiskSpaceException('test');
    }
}
