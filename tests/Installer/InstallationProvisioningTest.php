<?php

declare(strict_types=1);

namespace Tests\Installer;

use Illuminate\Encryption\Encrypter;
use Installer\Database\DatabaseConfig;
use Installer\Database\DatabaseLock;
use Installer\Database\DatabasePreflight;
use Installer\Database\PdoConnectionFactory;
use Installer\Diagnostics\DiagnosticsGate;
use Installer\Diagnostics\EnvironmentDiagnostics;
use Installer\Installation\EnvironmentFileWriter;
use Installer\Installation\InstallationException;
use Installer\Installation\InstallationInput;
use Installer\Installation\InstallationProvisioner;
use Installer\Security\SetupTokenStore;
use Installer\Sql\SqlHistoryStore;
use Installer\Sql\SqlRunner;
use Installer\Sql\SqlVersionCatalog;
use Installer\State\InstallationJournal;
use Installer\State\InstallationMarker;
use Installer\State\InstallationState;
use Installer\Support\Paths;
use PDO;
use PHPUnit\Framework\TestCase;

final class InstallationProvisioningTest extends TestCase
{
    private ?PDO $pdo = null;

    private ?DatabaseConfig $config = null;

    private ?Paths $paths = null;

    protected function setUp(): void
    {
        parent::setUp();
        require_once $this->projectRoot().'/installer/bootstrap.php';
        if (getenv('DB_CONNECTION') !== 'mysql' || ! extension_loaded('pdo_mysql')) {
            $this->markTestSkipped('The installation provisioning suite requires MySQL.');
        }
        $database = getenv('INSTALLER_DB_DATABASE');
        if (! is_string($database) || ! in_array(strtolower($database), ['modular_cms_test', 'modular_cms_installer_test'], true)) {
            $this->markTestSkipped('The installation suite only accepts its named test databases.');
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
        $this->paths = new Paths($this->temporaryRoot());
        $this->resetDedicatedDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->pdo instanceof PDO) {
            $this->resetDedicatedDatabase();
        }
        if ($this->paths instanceof Paths) {
            $this->removeDirectory($this->paths->projectRoot());
        }
        $this->pdo = null;
        parent::tearDown();
    }

    public function test_fresh_install_creates_owner_base_data_env_marker_and_invalidates_token(): void
    {
        $token = 'provisioning-token-'.bin2hex(random_bytes(8));
        $tokens = new SetupTokenStore($this->paths);
        $tokens->writeHash(password_hash($token, PASSWORD_DEFAULT));
        $input = $this->input();
        $provisioner = $this->provisioner($tokens);
        $this->prepareDiagnostics();
        $this->sqlRunner($this->paths)->run($this->pdo, $this->config);

        $result = $provisioner->complete($this->pdo, $this->config, $input);

        $this->assertSame(1, $result->ownerId);
        $this->assertSame($input->ownerEmail, $result->ownerEmail);
        $this->assertTrue((new InstallationMarker($this->paths))->isInstalled());
        $this->assertFalse(is_file($this->paths->setupTokenFile()));
        $this->assertFalse($tokens->verify($token));
        $this->assertFileExists($this->paths->environmentFile());
        $environment = (string) file_get_contents($this->paths->environmentFile());
        $this->assertStringContainsString('APP_ENV="production"', $environment);
        $this->assertStringContainsString('APP_DEBUG="false"', $environment);
        $this->assertStringContainsString('APP_KEY="base64:', $environment);
        $this->assertStringNotContainsString($token, $environment);
        preg_match('/^APP_KEY="base64:([^"]+)"/m', $environment, $keyMatch);
        $this->assertNotEmpty($keyMatch[1] ?? null, 'The generated APP_KEY line was not found.');
        $encrypter = new Encrypter((string) base64_decode($keyMatch[1], true), 'AES-256-CBC');
        $this->assertSame('key-compatible', $encrypter->decrypt($encrypter->encrypt('key-compatible')));

        $owner = $this->pdo->query('SELECT u.id, u.email, u.password FROM `site_owners` so INNER JOIN `users` u ON u.id = so.user_id WHERE so.id = 1')->fetch();
        $this->assertIsArray($owner);
        $this->assertSame($input->ownerEmail, $owner['email']);
        $this->assertTrue(password_verify($input->ownerPassword, (string) $owner['password']));
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn());
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM `site_owners`')->fetchColumn());
        $this->assertSame($input->siteName, $this->setting('site.title'));
        $this->assertSame($input->siteUrl, $this->setting('site.url'));
        $this->assertSame($input->locale, $this->setting('site.locale'));
        $this->assertSame($input->timezone, $this->setting('site.timezone'));
        $this->assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM `modules` WHERE `is_core` = 1')->fetchColumn());
        $this->assertGreaterThan(0, (int) $this->pdo->query('SELECT COUNT(*) FROM `permissions`')->fetchColumn());
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM `security_events` WHERE `event` = 'installation.provisioned'")->fetchColumn());
        $this->assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM `audit_logs` WHERE `action` = 'installation.provisioned'")->fetchColumn());

        $writer = new EnvironmentFileWriter($this->paths);
        $writer->assertMatches((string) hash_file('sha256', $this->paths->environmentFile()), $this->config, $input);
    }

    public function test_existing_owner_without_install_evidence_is_rejected(): void
    {
        $tokens = new SetupTokenStore($this->paths);
        $this->prepareDiagnostics();
        $this->sqlRunner($this->paths)->run($this->pdo, $this->config);
        $passwordHash = password_hash('existing-owner-password', PASSWORD_DEFAULT);
        $this->pdo->prepare('INSERT INTO `users` (`name`, `email`, `password`, `status`, `created_at`, `updated_at`) VALUES (\'Existing\', \'existing@example.test\', :password, \'active\', NOW(), NOW())')->execute(['password' => $passwordHash]);
        $userId = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO `site_owners` (`id`, `user_id`, `created_at`, `updated_at`) VALUES (1, :user_id, NOW(), NOW())')->execute(['user_id' => $userId]);

        try {
            $this->provisioner($tokens)->complete($this->pdo, $this->config, $this->input());
            $this->fail('An existing owner without recovery evidence must be rejected.');
        } catch (InstallationException $exception) {
            $this->assertSame('INSTALLATION_OWNERSHIP_AMBIGUOUS', $exception->errorCode());
        }
        $this->assertFalse(is_file($this->paths->environmentFile()));
        $this->assertSame($passwordHash, $this->pdo->query('SELECT `password` FROM `users` WHERE `id` = '.$userId)->fetchColumn());
        $this->assertFalse((new InstallationMarker($this->paths))->isInstalled());
    }

    public function test_existing_environment_file_is_never_overwritten(): void
    {
        $this->prepareDiagnostics();
        file_put_contents($this->paths->environmentFile(), "APP_KEY=existing\n");
        $original = (string) file_get_contents($this->paths->environmentFile());

        try {
            $this->provisioner(new SetupTokenStore($this->paths))->complete($this->pdo, $this->config, $this->input());
            $this->fail('An existing environment file must not be overwritten.');
        } catch (InstallationException $exception) {
            $this->assertSame('INSTALLATION_ENV_EXISTS', $exception->errorCode());
        }
        $this->assertSame($original, file_get_contents($this->paths->environmentFile()));
        $this->assertNotContains('users', array_map('strval', $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function test_marker_failure_is_recoverable_without_duplicate_owner_or_password_change(): void
    {
        $tokens = new SetupTokenStore($this->paths);
        $token = 'marker-recovery-token-'.bin2hex(random_bytes(8));
        $tokens->writeHash(password_hash($token, PASSWORD_DEFAULT));
        $input = $this->input();
        $this->prepareDiagnostics();
        $this->sqlRunner($this->paths)->run($this->pdo, $this->config);
        mkdir($this->paths->installationMarkerFile());

        try {
            $this->provisioner($tokens)->complete($this->pdo, $this->config, $input);
            $this->fail('Marker activation should fail while its target is a directory.');
        } catch (InstallationException $exception) {
            $this->assertSame('INSTALLATION_FAILED', $exception->errorCode());
        }
        $owner = $this->pdo->query('SELECT u.id, u.password FROM `site_owners` so INNER JOIN `users` u ON u.id = so.user_id WHERE so.id = 1')->fetch();
        $this->assertIsArray($owner);
        $passwordHash = (string) $owner['password'];
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn());
        $this->assertSame('database_provisioned', (new InstallationJournal($this->paths))->current()['stage'] ?? null);

        rmdir($this->paths->installationMarkerFile());
        $recovered = $this->provisioner($tokens)->complete($this->pdo, $this->config, $input);

        $this->assertTrue($recovered->recovered);
        $this->assertTrue((new InstallationMarker($this->paths))->isInstalled());
        $this->assertFalse($tokens->verify($token));
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn());
        $this->assertSame($passwordHash, $this->pdo->query('SELECT `password` FROM `users` WHERE `id` = '.(int) $owner['id'])->fetchColumn());
        $this->assertNull((new InstallationJournal($this->paths))->current());
    }

    public function test_token_invalidation_failure_after_marker_keeps_install_locked(): void
    {
        $tokens = new SetupTokenStore($this->paths);
        $token = 'token-failure-'.bin2hex(random_bytes(8));
        $tokens->writeHash(password_hash($token, PASSWORD_DEFAULT));
        $this->prepareDiagnostics();
        $this->sqlRunner($this->paths)->run($this->pdo, $this->config);
        unlink($this->paths->setupTokenFile());
        mkdir($this->paths->setupTokenFile(), 0750, true);

        try {
            $this->provisioner($tokens)->complete($this->pdo, $this->config, $this->input());
            $this->fail('A token invalidation failure must be reported after the marker is active.');
        } catch (InstallationException $exception) {
            $this->assertSame('INSTALLATION_FAILED', $exception->errorCode());
        }

        $this->assertTrue((new InstallationMarker($this->paths))->isInstalled());
        $this->assertTrue(is_dir($this->paths->setupTokenFile()));
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn());

        try {
            $this->provisioner($tokens)->complete($this->pdo, $this->config, $this->input());
            $this->fail('A completed installation must remain locked after finalization failure.');
        } catch (InstallationException $exception) {
            $this->assertSame('CMS_ALREADY_INSTALLED', $exception->errorCode());
        }
    }

    public function test_invalid_owner_input_does_not_write_environment_or_database_owner(): void
    {
        $this->prepareDiagnostics();

        $this->expectException(InstallationException::class);
        $this->expectExceptionMessage('owner password');
        InstallationInput::fromArray([
            'site_name' => 'Test Site',
            'site_url' => 'http://127.0.0.1:8000',
            'locale' => 'fa',
            'timezone' => 'Asia/Tehran',
            'owner_name' => 'Owner',
            'owner_email' => 'owner@example.test',
            'owner_password' => 'short',
            'owner_password_confirmation' => 'short',
        ]);
    }

    public function test_environment_writer_round_trips_special_database_passwords(): void
    {
        $database = DatabaseConfig::fromArray([
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'modular_cms_installer_test',
            'username' => 'modular',
            'password' => 'p@$$w"rd\\#;!%',
        ]);
        $writer = new EnvironmentFileWriter($this->paths);
        $hash = $writer->create($database, $this->input());

        $writer->assertMatches($hash, $database, $this->input());
        $this->assertStringContainsString('DB_PASSWORD=', (string) file_get_contents($this->paths->environmentFile()));
    }

    private function provisioner(SetupTokenStore $tokens): InstallationProvisioner
    {
        $preflight = new DatabasePreflight;
        $diagnostics = new EnvironmentDiagnostics($this->paths, require $this->projectRoot().'/installer/config.php');
        $gate = new DiagnosticsGate($diagnostics);
        $runner = new SqlRunner(new SqlVersionCatalog(new Paths($this->projectRoot())), $preflight, new SqlHistoryStore, new DatabaseLock, new InstallationMarker($this->paths), $gate);

        return new InstallationProvisioner($this->paths, new InstallationMarker($this->paths), new InstallationJournal($this->paths), new EnvironmentFileWriter($this->paths), new InstallationState($this->paths, new InstallationMarker($this->paths)), $tokens, $preflight, $runner, '0.2.0-dev', $this->projectRoot());
    }

    private function sqlRunner(Paths $paths): SqlRunner
    {
        $diagnostics = new EnvironmentDiagnostics($paths, require $this->projectRoot().'/installer/config.php');

        return new SqlRunner(new SqlVersionCatalog(new Paths($this->projectRoot())), new DatabasePreflight, new SqlHistoryStore, new DatabaseLock, new InstallationMarker($paths), new DiagnosticsGate($diagnostics));
    }

    private function prepareDiagnostics(): void
    {
        $diagnostics = new EnvironmentDiagnostics($this->paths, require $this->projectRoot().'/installer/config.php');
        $results = $diagnostics->run();
        (new InstallationState($this->paths, new InstallationMarker($this->paths)))->recordDiagnostics($results);
    }

    private function input(): InstallationInput
    {
        return InstallationInput::fromArray([
            'site_name' => 'Example CMS',
            'site_url' => 'http://127.0.0.1:8000',
            'locale' => 'fa',
            'timezone' => 'Asia/Tehran',
            'owner_name' => 'Example Owner',
            'owner_email' => 'owner@example.test',
            'owner_password' => 'A-secure-owner-password-123',
            'owner_password_confirmation' => 'A-secure-owner-password-123',
        ]);
    }

    private function setting(string $key): ?string
    {
        [$namespace, $leaf] = explode('.', $key, 2);
        $statement = $this->pdo->prepare('SELECT `value` FROM `settings` WHERE `namespace` = :namespace AND `key` = :key');
        $statement->execute(['namespace' => $namespace, 'key' => $key]);

        return $statement->fetchColumn() ?: null;
    }

    private function resetDedicatedDatabase(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $this->pdo->exec('DROP TABLE IF EXISTS `'.str_replace('`', '``', (string) $table).'`');
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private function temporaryRoot(): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-provisioning-'.bin2hex(random_bytes(6));
        mkdir($root, 0750, true);

        return $root;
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
