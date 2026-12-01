<?php

declare(strict_types=1);

namespace Tests\Installer;

use Installer\Diagnostics\DiagnosticResult;
use Installer\Security\InstallationLock;
use Installer\Security\SetupTokenStore;
use Installer\State\InstallationState;
use Installer\Support\Paths;
use PHPUnit\Framework\TestCase;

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

    public function test_token_state_and_installation_lock_are_private_and_reusable(): void
    {
        require_once $this->projectRoot().'/installer/bootstrap.php';
        $root = $this->temporaryRoot();
        mkdir($root.'/storage', 0750, true);
        $paths = new Paths($root);
        $store = new SetupTokenStore($paths);
        $token = 'local-test-token-'.bin2hex(random_bytes(8));
        $store->writeHash(password_hash($token, PASSWORD_DEFAULT));

        $this->assertTrue($store->verify($token));
        $this->assertFalse($store->verify('wrong-token'));
        $this->assertStringNotContainsString($token, (string) file_get_contents($paths->setupTokenFile()));

        $state = new InstallationState($paths);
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
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($directory);
    }
}
