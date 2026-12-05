<?php

declare(strict_types=1);

namespace Tests\Installer;

use Installer\Diagnostics\DiagnosticResult;
use Installer\Diagnostics\EnvironmentDiagnostics;
use Installer\Security\InstallationLock;
use Installer\Security\SessionManager;
use Installer\Security\SetupTokenStore;
use Installer\State\InstallationMarker;
use Installer\State\InstallationState;
use Installer\Support\DocumentRootResolver;
use Installer\Support\JsonFileStore;
use Installer\Support\Paths;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class InstallerStandaloneTest extends TestCase
{
    public function test_bootstrap_runs_without_vendor_or_laravel_bootstrap(): void
    {
        $bootstrap = var_export($this->projectRoot().'/installer/bootstrap.php', true);
        [$exitCode, $output] = $this->runStandalone("require {$bootstrap}; \$app = require {$bootstrap}; echo class_exists('Illuminate\\Foundation\\Application', false) ? 'framework-loaded' : 'standalone';");

        $this->assertSame(0, $exitCode, $output);
        $this->assertSame('standalone', trim($output));
    }

    public function test_php_n_diagnostics_reports_missing_extensions_without_fatal_error(): void
    {
        $root = $this->temporaryRoot();
        $bootstrap = var_export($this->projectRoot().'/installer/bootstrap.php', true);
        $config = var_export($this->projectRoot().'/installer/config.php', true);
        $code = "require {$bootstrap}; \$root = ".var_export($root, true)."; mkdir(\$root.'/public', 0750, true); mkdir(\$root.'/storage', 0750, true); \$diagnostics = new \\Installer\\Diagnostics\\EnvironmentDiagnostics(new \\Installer\\Support\\Paths(\$root), require {$config}); \$results = \$diagnostics->run(); echo \$results[1]->status;";
        [$exitCode, $output] = $this->runStandalone($code);
        $this->removeDirectory($root);

        $this->assertSame(0, $exitCode, $output);
        $this->assertSame('failed', trim($output));
    }

    public function test_document_root_resolver_accepts_cpanel_public_html_and_rejects_project_root(): void
    {
        require_once $this->projectRoot().'/installer/bootstrap.php';
        $root = $this->temporaryRoot();
        $projectRoot = $root.'/site';
        $documentRoot = $root.'/public_html';
        mkdir($projectRoot, 0750, true);
        mkdir($documentRoot, 0750, true);

        try {
            $resolver = new DocumentRootResolver(new Paths($projectRoot));
            $resolved = $resolver->resolve($documentRoot);

            $this->assertSame(realpath($documentRoot), $resolved);
            $this->assertTrue($resolver->isSupportedPublicRoot($resolved));
            $this->expectException(RuntimeException::class);
            $resolver->resolve($projectRoot);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function test_token_state_and_installation_lock_are_private_and_reusable(): void
    {
        require_once $this->projectRoot().'/installer/bootstrap.php';
        $root = $this->temporaryRoot();
        mkdir($root.'/storage', 0750, true);
        $paths = new Paths($root);
        $store = new SetupTokenStore($paths);
        $marker = new InstallationMarker($paths);
        $token = 'local-test-token-'.bin2hex(random_bytes(8));
        $store->writeHash(password_hash($token, PASSWORD_DEFAULT));

        $this->assertTrue($store->verify($token));
        $this->assertFalse($store->verify('wrong-token'));
        $this->assertStringNotContainsString($token, (string) file_get_contents($paths->setupTokenFile()));

        $state = new InstallationState($paths, $marker);
        $this->assertSame('not_started', $state->current()['status']);
        $state->beginDiagnostics();
        $state->recordDiagnostics([new DiagnosticResult('test', 'Test', 'Test', 'passed', 'critical', 'None')]);
        $this->assertSame('diagnostics_passed', $state->current()['status']);

        $first = new InstallationLock($paths);
        $second = new InstallationLock($paths);
        $this->assertTrue($first->acquire());
        $this->assertFalse($second->acquire());
        $first->release();
        $this->assertTrue($second->acquire());
        $second->release();
        $this->removeDirectory($root);
    }

    public function test_editable_state_cannot_lock_a_trial_but_protected_marker_does(): void
    {
        $root = $this->temporaryRoot();
        mkdir($root.'/storage', 0750, true);
        $paths = new Paths($root);
        $marker = new InstallationMarker($paths);
        $state = new InstallationState($paths, $marker);

        (new JsonFileStore($paths->stateFile(), $paths))->write(['status' => 'installed']);
        $this->assertSame('not_started', $state->current()['status']);
        $state->beginDiagnostics();

        $marker->activate();
        $this->assertTrue($marker->isInstalled());
        $this->assertSame('installed', $state->current()['status']);
        $this->expectException(RuntimeException::class);
        $state->beginDiagnostics();
    }

    public function test_database_form_never_persists_password_in_session(): void
    {
        $root = $this->temporaryRoot();
        mkdir($root.'/storage', 0750, true);
        $paths = new Paths($root);
        $secret = 'database-secret-'.bin2hex(random_bytes(8));
        $manager = new SessionManager($paths, 900);
        try {
            $manager->setDatabaseSafeForm([
                'host' => '127.0.0.1',
                'port' => 3306,
                'database' => 'modular_cms_test',
                'username' => 'modular',
                'password' => $secret,
            ]);
            $this->assertArrayNotHasKey('password', $manager->databaseForm());
            session_write_close();
            $sessionFiles = glob($paths->sessionsDirectory().DIRECTORY_SEPARATOR.'sess_*') ?: [];
            $this->assertNotEmpty($sessionFiles);
            foreach ($sessionFiles as $sessionFile) {
                $this->assertStringNotContainsString($secret, (string) file_get_contents($sessionFile));
            }
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $this->removeDirectory($root);
        }
    }

    public function test_private_path_guard_and_public_exposure_reject_symlinks(): void
    {
        if (! function_exists('symlink')) {
            $this->markTestSkipped('Symlink support is unavailable.');
        }

        $root = $this->temporaryRoot();
        mkdir($root.'/storage', 0750, true);
        mkdir($root.'/public', 0750, true);
        mkdir($root.'/outside', 0750, true);
        $stateLink = $root.'/storage/installer';
        if (! @symlink($root.'/outside', $stateLink)) {
            $this->removeDirectory($root);
            $this->markTestSkipped('The current PHP process cannot create symlinks.');
        }

        $this->expectException(RuntimeException::class);
        (new Paths($root))->ensureStateDirectory();
    }

    public function test_public_exposure_diagnostic_reports_sensitive_symlink(): void
    {
        if (! function_exists('symlink')) {
            $this->markTestSkipped('Symlink support is unavailable.');
        }

        $root = $this->temporaryRoot();
        mkdir($root.'/storage', 0750, true);
        mkdir($root.'/public', 0750, true);
        mkdir($root.'/private-app', 0750, true);
        if (! @symlink($root.'/private-app', $root.'/public/app')) {
            $this->removeDirectory($root);
            $this->markTestSkipped('The current PHP process cannot create symlinks.');
        }

        $results = (new EnvironmentDiagnostics(new Paths($root), require $this->projectRoot().'/installer/config.php'))->run();
        $exposure = array_values(array_filter($results, static fn ($result): bool => $result->id === 'filesystem.public_exposure'))[0];
        $this->assertSame('failed', $exposure->status);
        $this->assertContains('app', $exposure->details['exposed_paths']);
        $this->removeDirectory($root);
    }

    public function test_installation_marker_symlink_is_not_accepted(): void
    {
        if (! function_exists('symlink')) {
            $this->markTestSkipped('Symlink support is unavailable.');
        }

        $root = $this->temporaryRoot();
        mkdir($root.'/storage', 0750, true);
        $paths = new Paths($root);
        $paths->ensureStateDirectory();
        $outside = $root.'/outside.marker';
        file_put_contents($outside, 'MODULAR_CMS_INSTALLATION_COMPLETED_V1');
        if (! @symlink($outside, $paths->installationMarkerFile())) {
            $this->removeDirectory($root);
            $this->markTestSkipped('The current PHP process cannot create symlinks.');
        }

        $this->expectException(RuntimeException::class);
        (new InstallationMarker($paths))->isInstalled();
    }

    /** @return array{0: int, 1: string} */
    private function runStandalone(string $code): array
    {
        $command = escapeshellarg(PHP_BINARY).' -n -r '.escapeshellarg($code);
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        return [$exitCode, implode(PHP_EOL, $output)];
    }

    private function temporaryRoot(): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-installer-'.bin2hex(random_bytes(6));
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
            if ($item->isLink()) {
                unlink($item->getPathname());
            } elseif ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($directory);
    }
}
