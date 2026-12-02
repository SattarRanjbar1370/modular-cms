<?php

declare(strict_types=1);

namespace Tests\Installer;

use Installer\Database\DatabaseConfig;
use Installer\Database\DatabaseConnectionException;
use Installer\Database\DatabaseInputException;
use Installer\Database\DatabaseLock;
use Installer\Database\DatabasePreflight;
use Installer\Database\PdoConnectionFactory;
use Installer\Sql\SqlCatalogException;
use Installer\Sql\SqlHistoryStore;
use Installer\Sql\SqlRunner;
use Installer\Sql\SqlRunnerException;
use Installer\Sql\SqlScriptParser;
use Installer\Sql\SqlVersionCatalog;
use Installer\State\InstallationMarker;
use Installer\Support\Paths;
use PDO;
use PHPUnit\Framework\TestCase;

final class InstallerDatabaseTest extends TestCase
{
    private ?PDO $pdo = null;

    private ?DatabaseConfig $config = null;

    private ?Paths $paths = null;

    private ?SqlVersionCatalog $catalog = null;

    private ?DatabasePreflight $preflight = null;

    private ?SqlHistoryStore $history = null;

    protected function setUp(): void
    {
        parent::setUp();
        require_once $this->projectRoot().'/installer/bootstrap.php';
        if (getenv('DB_CONNECTION') !== 'mysql' || ! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('The installer database integration suite requires MySQL.');
        }
        $database = getenv('INSTALLER_DB_DATABASE');
        if (! is_string($database) || ! in_array(strtolower($database), ['modular_cms_test', 'modular_cms_installer_test'], true)) {
            $this->markTestSkipped('The installer database suite only accepts its named test databases.');
        }
        try {
            $this->config = DatabaseConfig::fromArray([
                'host' => getenv('INSTALLER_DB_HOST') ?: '127.0.0.1',
                'port' => getenv('INSTALLER_DB_PORT') ?: '3306',
                'database' => $database,
                'username' => getenv('INSTALLER_DB_USERNAME') ?: 'modular',
                'password' => getenv('INSTALLER_DB_PASSWORD') ?: 'modular_password',
            ]);
            $this->pdo = (new PdoConnectionFactory)->connect($this->config);
        } catch (\Throwable) {
            $this->markTestSkipped('The configured MySQL installer test database is unavailable.');
        }
        $this->paths = new Paths($this->projectRoot());
        $this->catalog = new SqlVersionCatalog($this->paths);
        $this->preflight = new DatabasePreflight;
        $this->history = new SqlHistoryStore;
        $this->resetDedicatedDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO) {
            $this->resetDedicatedDatabase();
        }
        $this->pdo = null;
        parent::tearDown();
    }

    public function test_fresh_mysql_schema_runs_all_versions_and_rerun_is_safe(): void
    {
        $result = $this->runner()->run($this->pdo, $this->config);

        $this->assertSame('applied', $result->status);
        $this->assertCount(5, $result->versions);
        $inspection = $this->preflight->inspect($this->pdo);
        $this->assertSame('cms_initialized', $inspection->status);
        $this->assertSame([], $inspection->missingStructure);
        $this->assertCount(5, $this->history->rows($this->pdo));
        $this->assertSame(['applied'], array_values(array_unique(array_column($this->history->rows($this->pdo), 'status'))));

        $rerun = $this->runner()->run($this->pdo, $this->config);
        $this->assertSame('already_applied', $rerun->status);
        $this->assertCount(5, $rerun->versions);
    }

    public function test_partial_and_mid_version_execution_resume_without_destructive_rollback(): void
    {
        $versions = $this->catalog->versions();
        $this->history->ensure($this->pdo);
        foreach (array_slice($versions, 0, 3) as $version) {
            $this->history->insertPending($this->pdo, $version);
            $this->history->markRunning($this->pdo, $version->version);
            $this->executeRawVersion($version->path);
            $this->assertSame([], $this->preflight->missingForVersion($this->pdo, $version->version));
            $this->history->markApplied($this->pdo, $version->version, 0.001);
        }

        $version4 = $versions[3];
        $this->pdo->exec('ALTER TABLE `posts` ADD COLUMN `revision_version` INT UNSIGNED NOT NULL DEFAULT 0');
        $this->history->insertPending($this->pdo, $version4);
        $this->history->markRunning($this->pdo, $version4->version);
        $this->history->markRecoveryRequired($this->pdo, $version4->version, 'SQL_EXECUTION_FAILED', 0.001);

        $result = $this->runner()->run($this->pdo, $this->config);
        $this->assertSame('applied', $result->status);
        $this->assertSame([], $this->preflight->missingForVersion($this->pdo, 4));
        $this->assertSame([], $this->preflight->missingForVersion($this->pdo, 5));
        $this->assertSame(['applied'], array_values(array_unique(array_column($this->history->rows($this->pdo), 'status'))));
    }

    public function test_foreign_database_checksum_and_database_lock_are_safe(): void
    {
        $this->pdo->exec('CREATE TABLE `foreign_fixture` (`id` INT NOT NULL) ENGINE=InnoDB');
        $inspection = $this->preflight->inspect($this->pdo);
        $this->assertSame('foreign_database', $inspection->status);
        $this->assertFalse($inspection->canProceed);
        try {
            $this->runner()->run($this->pdo, $this->config);
            $this->fail('Foreign databases must be rejected.');
        } catch (SqlRunnerException $exception) {
            $this->assertSame('DB_FOREIGN_TABLES', $exception->errorCode());
        }
        $this->assertFalse($this->tableExists('cms_schema_versions'));

        $this->pdo->exec('DROP TABLE `foreign_fixture`');
        $this->history->ensure($this->pdo);
        $version = $this->catalog->versions()[0];
        $this->pdo->prepare('INSERT INTO `cms_schema_versions` (`version`, `filename`, `checksum`, `status`) VALUES (1, :filename, :checksum, \'pending\')')->execute(['filename' => $version->filename, 'checksum' => str_repeat('0', 64)]);
        try {
            $this->runner()->run($this->pdo, $this->config);
            $this->fail('Checksum changes must be rejected.');
        } catch (SqlRunnerException $exception) {
            $this->assertSame('SQL_CHECKSUM_MISMATCH', $exception->errorCode());
        }

        $second = (new PdoConnectionFactory)->connect($this->config);
        $firstLock = new DatabaseLock;
        $secondLock = new DatabaseLock;
        $this->assertTrue($firstLock->acquire($this->pdo, $this->config));
        $this->assertFalse($secondLock->acquire($second, $this->config, 0));
        $firstLock->release($this->pdo);
        $this->assertTrue($secondLock->acquire($second, $this->config, 0));
        $secondLock->release($second);
        $second = null;
    }

    public function test_input_and_connection_errors_do_not_expose_credentials_or_allow_dsn_injection(): void
    {
        try {
            DatabaseConfig::fromArray(['host' => '127.0.0.1;DROP DATABASE x', 'port' => '3306', 'database' => 'modular_cms_test', 'username' => 'modular', 'password' => 'secret']);
            $this->fail('DSN injection input must be rejected.');
        } catch (DatabaseInputException $exception) {
            $this->assertSame('INVALID_DATABASE_HOST', $exception->errorCode());
        }

        $secret = 'wrong-password-'.bin2hex(random_bytes(8));
        $wrong = DatabaseConfig::fromArray(array_merge($this->config->safeArray(), ['password' => $secret]));
        try {
            (new PdoConnectionFactory)->connect($wrong);
            $this->fail('Invalid credentials must fail.');
        } catch (DatabaseConnectionException $exception) {
            $this->assertSame('DB_CONNECTION_FAILED', $exception->errorCode());
            $this->assertStringNotContainsString($secret, $exception->getMessage());
        }
    }

    public function test_catalog_detects_missing_versions_and_parser_handles_literals(): void
    {
        $this->assertCount(5, $this->catalog->versions());
        $this->assertSame(hash_file('sha256', $this->catalog->versions()[0]->path), $this->catalog->versions()[0]->checksum);
        $this->assertCount(1, SqlScriptParser::split("INSERT INTO t (value) VALUES ('a;b'); -- comment\n"));

        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-catalog-'.bin2hex(random_bytes(6));
        mkdir($root.'/database/versions', 0750, true);
        file_put_contents($root.'/database/versions/0001_first.sql', 'SELECT 1;');
        file_put_contents($root.'/database/versions/0003_third.sql', 'SELECT 3;');
        try {
            (new SqlVersionCatalog(new Paths($root)))->versions();
            $this->fail('Missing SQL versions must be rejected.');
        } catch (SqlCatalogException $exception) {
            $this->assertSame('SQL_VERSION_MISSING', $exception->errorCode());
        } finally {
            $this->removeDirectory($root);
        }
    }

    private function runner(): SqlRunner
    {
        $marker = new InstallationMarker($this->paths);

        return new SqlRunner($this->catalog, $this->preflight, $this->history, new DatabaseLock, $marker);
    }

    private function executeRawVersion(string $path): void
    {
        $sql = file_get_contents($path);
        $this->assertIsString($sql);
        foreach (SqlScriptParser::split($sql) as $statement) {
            $this->pdo->exec($statement);
        }
    }

    private function tableExists(string $table): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name');
        $statement->execute(['table_name' => $table]);

        return (int) $statement->fetchColumn() > 0;
    }

    private function resetDedicatedDatabase(): void
    {
        if (! $this->pdo instanceof PDO) {
            return;
        }
        $tables = $this->pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                $quoted = '`'.str_replace('`', '``', (string) $table).'`';
                $this->pdo->exec('DROP TABLE IF EXISTS '.$quoted);
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function projectRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($directory);
    }
}
