<?php

declare(strict_types=1);

namespace Installer\Security;

use Installer\Support\Paths;
use RuntimeException;

final class SessionManager
{
    public function __construct(private readonly Paths $paths, private readonly int $ttl) {}

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $this->expireIfNeeded();

            return;
        }
        $sessions = $this->paths->sessionsDirectory();
        if (! is_dir($sessions) && ! mkdir($sessions, 0700, true) && ! is_dir($sessions)) {
            throw new RuntimeException('Installer sessions cannot be initialized.');
        }
        session_name('modular_cms_installer');
        session_save_path($sessions);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/installer',
            'secure' => $this->isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        if (! session_start()) {
            throw new RuntimeException('Installer session cannot be started.');
        }
        $this->expireIfNeeded();
    }

    public function authenticated(): bool
    {
        $this->start();

        return (bool) ($_SESSION['authenticated'] ?? false);
    }

    public function authenticate(): void
    {
        $this->start();
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['authenticated_at'] = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    public function logout(): void
    {
        $this->start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, (string) ($params['path'] ?? '/'), (string) ($params['domain'] ?? ''), (bool) ($params['secure'] ?? false), (bool) ($params['httponly'] ?? true));
        }
        session_destroy();
    }

    public function csrf(): string
    {
        $this->start();
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));

        return (string) $_SESSION['csrf'];
    }

    public function validCsrf(?string $token): bool
    {
        $expected = $this->csrf();

        return is_string($token) && $token !== '' && hash_equals($expected, $token);
    }

    public function flash(string $key, mixed $value = null): mixed
    {
        $this->start();
        if (func_num_args() === 1) {
            $value = $_SESSION['flash'][$key] ?? null;
            unset($_SESSION['flash'][$key]);

            return $value;
        }
        $_SESSION['flash'][$key] = $value;

        return null;
    }

    /** @param list<array<string, mixed>> $results */
    public function setDiagnostics(array $results): void
    {
        $this->start();
        $_SESSION['diagnostics'] = $results;
    }

    /** @return list<array<string, mixed>> */
    public function diagnostics(): array
    {
        $this->start();

        return is_array($_SESSION['diagnostics'] ?? null) ? $_SESSION['diagnostics'] : [];
    }

    private function expireIfNeeded(): void
    {
        if (! isset($_SESSION['authenticated_at'], $_SESSION['last_activity'])) {
            return;
        }
        if ((int) $_SESSION['last_activity'] + $this->ttl < time()) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['last_activity'] = time();
    }

    private function isHttps(): bool
    {
        return ($_SERVER['HTTPS'] ?? '') === 'on' || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }
}
