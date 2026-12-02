<?php

declare(strict_types=1);

namespace Tests\Installer;

use Installer\Security\SetupTokenStore;
use Installer\State\InstallationMarker;
use Installer\Support\JsonFileStore;
use Installer\Support\Paths;
use PHPUnit\Framework\TestCase;

final class InstallerHttpSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once $this->projectRoot().'/installer/bootstrap.php';
    }

    public function test_logout_requires_post_and_valid_csrf_without_changing_session(): void
    {
        $root = $this->temporaryRoot();
        $token = 'http-test-token-'.bin2hex(random_bytes(8));
        (new SetupTokenStore(new Paths($root)))->writeHash(password_hash($token, PASSWORD_DEFAULT));

        try {
            $initial = $this->httpRequest($root, 'GET', '/installer/');
            $csrf = (string) $initial['session']['csrf'];
            $login = $this->httpRequest($root, 'POST', '/installer/login', ['csrf' => $csrf, 'setup_token' => $token], $initial['session_id']);
            $this->assertTrue($login['session']['authenticated']);
            $this->assertNotSame($initial['session_id'], $login['session_id'], 'Authentication must regenerate the session ID.');

            $getLogout = $this->httpRequest($root, 'GET', '/installer/logout', [], $login['session_id']);
            $this->assertSame(404, $getLogout['status']);
            $this->assertTrue($getLogout['session']['authenticated']);

            $invalidPost = $this->httpRequest($root, 'POST', '/installer/logout', ['csrf' => 'invalid'], $login['session_id']);
            $this->assertSame(400, $invalidPost['status']);
            $this->assertTrue($invalidPost['session']['authenticated']);

            $validPost = $this->httpRequest($root, 'POST', '/installer/logout', ['csrf' => $login['session']['csrf']], $login['session_id']);
            $this->assertFalse($validPost['session']['authenticated'] ?? false);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function test_http_session_expiration_and_failed_login_limit_are_enforced(): void
    {
        $root = $this->temporaryRoot();
        $token = 'http-limit-token-'.bin2hex(random_bytes(8));
        (new SetupTokenStore(new Paths($root)))->writeHash(password_hash($token, PASSWORD_DEFAULT));

        try {
            $initial = $this->httpRequest($root, 'GET', '/installer/', [], null, false, '127.0.0.21');
            $sessionId = $initial['session_id'];
            $csrf = (string) $initial['session']['csrf'];
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $failed = $this->httpRequest($root, 'POST', '/installer/login', ['csrf' => $csrf, 'setup_token' => 'wrong-token'], $sessionId, false, '127.0.0.21');
                $sessionId = $failed['session_id'];
                $this->assertFalse($failed['session']['authenticated'] ?? false);
            }

            $blocked = $this->httpRequest($root, 'POST', '/installer/login', ['csrf' => $csrf, 'setup_token' => $token], $sessionId, false, '127.0.0.21');
            $this->assertFalse($blocked['session']['authenticated'] ?? false);
            $this->assertStringNotContainsString($token, $blocked['body']);
            $this->assertTokenAbsentFromFiles($root, $token);

            $fresh = $this->httpRequest($root, 'GET', '/installer/', [], null, false, '127.0.0.22');
            $authenticated = $this->httpRequest($root, 'POST', '/installer/login', ['csrf' => $fresh['session']['csrf'], 'setup_token' => $token], $fresh['session_id'], false, '127.0.0.22');
            $this->assertTrue($authenticated['session']['authenticated']);
            $expired = $this->httpRequest($root, 'POST', '/installer/diagnostics', ['csrf' => $authenticated['session']['csrf']], $authenticated['session_id'], true, '127.0.0.22');
            $this->assertFalse($expired['session']['authenticated'] ?? false);
            $this->assertTokenAbsentFromFiles($root, $token);
        } finally {
            $this->removeDirectory($root);
        }
    }

    public function test_protected_installation_marker_blocks_old_token_and_state_json_cannot_lock_trial(): void
    {
        $root = $this->temporaryRoot();
        $token = 'http-marker-token-'.bin2hex(random_bytes(8));
        $paths = new Paths($root);
        (new SetupTokenStore($paths))->writeHash(password_hash($token, PASSWORD_DEFAULT));
        $marker = new InstallationMarker($paths);
        $marker->activate();

        try {
            $locked = $this->httpRequest($root, 'GET', '/installer/');
            $this->assertSame(410, $locked['status']);
            $this->assertStringContainsString('قفل', $locked['body']);

            $oldLogin = $this->httpRequest($root, 'POST', '/installer/login', ['csrf' => 'anything', 'setup_token' => $token]);
            $this->assertSame(410, $oldLogin['status']);
            $this->assertFalse($oldLogin['session']['authenticated'] ?? false);

            $oldDiagnostics = $this->httpRequest($root, 'POST', '/installer/diagnostics', ['csrf' => 'anything']);
            $this->assertSame(410, $oldDiagnostics['status']);
            $this->assertFalse($oldDiagnostics['session']['authenticated'] ?? false);
        } finally {
            $this->removeDirectory($root);
        }

        $trialRoot = $this->temporaryRoot();
        $trialPaths = new Paths($trialRoot);
        (new SetupTokenStore($trialPaths))->writeHash(password_hash('trial-token', PASSWORD_DEFAULT));
        (new JsonFileStore($trialPaths->stateFile(), $trialPaths))->write(['status' => 'installed']);
        try {
            $trial = $this->httpRequest($trialRoot, 'GET', '/installer/');
            $this->assertSame(200, $trial['status']);
            $this->assertStringContainsString('ورود امن', $trial['body']);
        } finally {
            $this->removeDirectory($trialRoot);
        }
    }

    public function test_database_routes_require_successful_diagnostics_and_recheck_environment(): void
    {
        $root = $this->temporaryRoot();
        $token = 'http-diagnostics-gate-'.bin2hex(random_bytes(8));
        (new SetupTokenStore(new Paths($root)))->writeHash(password_hash($token, PASSWORD_DEFAULT));

        try {
            $initial = $this->httpRequest($root, 'GET', '/installer/');
            $login = $this->httpRequest($root, 'POST', '/installer/login', ['csrf' => $initial['session']['csrf'], 'setup_token' => $token], $initial['session_id']);
            $blocked = $this->httpRequest($root, 'POST', '/installer/database/run', [
                'csrf' => $login['session']['csrf'],
                'confirm' => '1',
                'db_host' => '127.0.0.1',
                'db_port' => '3306',
                'db_name' => 'modular_cms_test',
                'db_username' => 'modular',
                'db_password' => 'not-used',
            ], $login['session_id']);

            $this->assertSame(303, $blocked['status']);
            $this->assertSame('DIAGNOSTICS_REQUIRED', $blocked['session']['database_result']['error_code'] ?? null);

            $diagnostics = $this->httpRequest($root, 'POST', '/installer/diagnostics', ['csrf' => $login['session']['csrf']], $login['session_id']);
            $this->assertSame(303, $diagnostics['status']);
            mkdir($root.'/public', 0750, true);
            mkdir($root.'/public/app', 0750, true);
            $stale = $this->httpRequest($root, 'POST', '/installer/database/run', [
                'csrf' => $diagnostics['session']['csrf'],
                'confirm' => '1',
                'db_host' => '127.0.0.1',
                'db_port' => '3306',
                'db_name' => 'modular_cms_test',
                'db_username' => 'modular',
                'db_password' => 'not-used',
            ], $diagnostics['session_id']);

            $this->assertSame(303, $stale['status']);
            $this->assertSame('DIAGNOSTICS_CRITICAL_FAILED', $stale['session']['database_result']['error_code'] ?? null);
            $state = (new JsonFileStore((new Paths($root))->stateFile(), new Paths($root)))->read([]);
            $this->assertSame('diagnostics_failed', $state['status'] ?? null);
        } finally {
            $this->removeDirectory($root);
        }
    }

    /** @param array<string, string> $post */
    /** @return array{status:int,session_id:string,session:array<string,mixed>,body:string} */
    private function httpRequest(string $root, string $method, string $uri, array $post = [], ?string $sessionId = null, bool $expire = false, string $ip = '127.0.0.30'): array
    {
        $bootstrap = var_export($this->projectRoot().'/installer/bootstrap.php', true);
        $rootCode = var_export($root, true);
        $serverCode = var_export([
            'REQUEST_URI' => $uri,
            'REQUEST_METHOD' => $method,
            'REMOTE_ADDR' => $ip,
            'SERVER_PORT' => '8000',
            'HTTPS' => '',
            'DOCUMENT_ROOT' => $root.'/public',
            'HTTP_HOST' => '127.0.0.1',
        ], true);
        $postCode = var_export($post, true);
        $cookieCode = var_export($sessionId === null ? [] : ['modular_cms_installer' => $sessionId], true);
        $expireCode = $expire ? "session_name('modular_cms_installer'); session_save_path(".var_export($root.'/storage/installer/sessions', true)."); session_id((string) (\$_COOKIE['modular_cms_installer'] ?? '')); session_start(); \$_SESSION['authenticated'] = true; \$_SESSION['authenticated_at'] = time() - 3600; \$_SESSION['last_activity'] = time() - 3600; session_write_close();" : '';
        $code = "define('INSTALLER_PROJECT_ROOT', {$rootCode}); \$_SERVER = {$serverCode}; \$_POST = {$postCode}; \$_COOKIE = {$cookieCode}; {$expireCode} ob_start(); register_shutdown_function(static function (): void { \$body = ob_get_clean() ?: ''; echo '__RESULT__'.json_encode(['status' => http_response_code() ?: 200, 'session_id' => session_id(), 'session' => (isset(\$_SESSION) && is_array(\$_SESSION)) ? \$_SESSION : [], 'body' => \$body], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }); \$application = require {$bootstrap}; \$application->handle();";
        $script = tempnam(sys_get_temp_dir(), 'modular-cms-http-');
        $this->assertNotFalse($script);
        file_put_contents($script, "<?php\n".$code);
        $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($script);
        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);
        unlink($script);
        $raw = implode(PHP_EOL, $output);
        $position = strrpos($raw, '__RESULT__');
        $this->assertSame(0, $exitCode, $raw);
        $this->assertNotFalse($position, $raw);
        $result = json_decode(substr($raw, $position + strlen('__RESULT__')), true);
        $this->assertIsArray($result, $raw);

        return $result;
    }

    private function assertTokenAbsentFromFiles(string $root, string $token): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $this->assertStringNotContainsString($token, (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    private function temporaryRoot(): string
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'modular-cms-http-'.bin2hex(random_bytes(6));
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
