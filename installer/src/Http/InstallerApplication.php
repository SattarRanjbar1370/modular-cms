<?php

declare(strict_types=1);

namespace Installer\Http;

use Installer\Diagnostics\DiagnosticResult;
use Installer\Diagnostics\EnvironmentDiagnostics;
use Installer\Security\AttemptLimiter;
use Installer\Security\InstallationLock;
use Installer\Security\SessionManager;
use Installer\Security\SetupTokenStore;
use Installer\State\InstallationMarker;
use Installer\State\InstallationState;
use Installer\Support\Paths;
use RuntimeException;

final class InstallerApplication
{
    /** @param array<string, mixed> $config */
    public function __construct(
        private readonly array $config,
        private readonly Paths $paths,
        private readonly SetupTokenStore $tokens,
        private readonly InstallationState $state,
        private readonly SessionManager $session,
        private readonly AttemptLimiter $attempts,
        private readonly InstallationLock $lock,
        private readonly EnvironmentDiagnostics $diagnostics,
        private readonly InstallationMarker $marker,
    ) {}

    public function handle(): void
    {
        $this->securityHeaders();
        try {
            $this->session->start();
            $path = rtrim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/installer/'), PHP_URL_PATH) ?: '/installer/'), '/');
            $path = $path === '' ? '/installer' : $path;
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            if ($method === 'POST' && $path === '/installer/logout') {
                $this->logout();

                return;
            }
            if ($this->marker->isInstalled()) {
                if ($method === 'GET' && $path === '/installer') {
                    $this->installedPage();

                    return;
                }
                $this->respond('نصب قبلاً تکمیل شده و نصاب قفل است.', 410);

                return;
            }
            if ($method === 'GET' && $path === '/installer') {
                $this->page();

                return;
            }
            if ($method === 'POST' && $path === '/installer/login') {
                $this->login();

                return;
            }
            if ($method === 'POST' && $path === '/installer/diagnostics') {
                $this->runDiagnostics();

                return;
            }
            $this->respond('صفحه موردنظر پیدا نشد.', 404);
        } catch (RuntimeException) {
            $this->respond('نصاب در حال حاضر نمی‌تواند درخواست را پردازش کند.', 503);
        } catch (\Throwable) {
            $this->respond('خطای کنترل‌شده در نصاب رخ داد.', 500);
        }
    }

    private function login(): void
    {
        if ($this->marker->isInstalled()) {
            $this->respond('نصب قبلاً تکمیل شده و ورود به نصاب ممکن نیست.', 410);

            return;
        }
        if (! $this->session->validCsrf($_POST['csrf'] ?? null)) {
            $this->respond('درخواست امنیتی معتبر نیست.', 400);

            return;
        }
        $key = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (! $this->attempts->allowed($key)) {
            $this->session->flash('error', 'تعداد تلاش‌ها بیش از حد مجاز است. بعداً دوباره تلاش کنید.');
            $this->redirect('/installer/');

            return;
        }
        $token = is_string($_POST['setup_token'] ?? null) ? trim($_POST['setup_token']) : '';
        if (! $this->tokens->verify($token)) {
            $this->attempts->failure($key);
            $this->session->flash('error', 'Setup Token معتبر نیست یا هنوز پیکربندی نشده است.');
            $this->redirect('/installer/');

            return;
        }
        $this->attempts->clear($key);
        $this->session->authenticate();
        $this->session->flash('success', 'دسترسی نصاب با موفقیت تأیید شد.');
        $this->redirect('/installer/');
    }

    private function runDiagnostics(): void
    {
        if ($this->marker->isInstalled()) {
            $this->respond('نصب قبلاً تکمیل شده و اجرای عملیات نصاب ممکن نیست.', 410);

            return;
        }
        if (! $this->session->authenticated()) {
            $this->redirect('/installer/');

            return;
        }
        if (! $this->session->validCsrf($_POST['csrf'] ?? null)) {
            $this->respond('درخواست امنیتی معتبر نیست.', 400);

            return;
        }
        if (! $this->lock->acquire()) {
            $this->session->flash('error', 'یک بررسی دیگر در حال اجراست.');
            $this->redirect('/installer/');

            return;
        }
        try {
            $this->state->beginDiagnostics();
            $results = $this->diagnostics->run();
            $this->state->recordDiagnostics($results);
            $this->session->setDiagnostics(array_map(static fn (DiagnosticResult $result): array => $result->toArray(), $results));
            $this->session->flash('success', 'بررسی محیط به پایان رسید.');
        } finally {
            $this->lock->release();
        }
        $this->redirect('/installer/');
    }

    private function logout(): void
    {
        if (! $this->session->validCsrf($_POST['csrf'] ?? null)) {
            $this->respond('درخواست امنیتی معتبر نیست.', 400);

            return;
        }
        $this->session->logout();
        $this->redirect('/installer/');
    }

    private function installedPage(): void
    {
        http_response_code(410);
        $this->respondHtml('<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Modular CMS Installer</title></head><body><main><h1>Modular CMS</h1><p>نصب قبلاً تکمیل شده است و نصاب مستقل قفل شده است.</p></main></body></html>');
    }

    private function page(): void
    {
        $authenticated = $this->session->authenticated();
        $state = $this->state->current();
        $error = $this->session->flash('error');
        $success = $this->session->flash('success');
        $results = $authenticated ? $this->session->diagnostics() : [];
        $title = $this->escape((string) ($this->config['name'] ?? 'Modular CMS').' Installer');
        $version = $this->escape((string) ($this->config['core_version'] ?? 'unknown'));
        $csrf = $this->escape($this->session->csrf());

        $body = $authenticated
            ? $this->dashboard($state, $results, $csrf, $error, $success)
            : $this->loginPage($csrf, $error, $success);
        $this->respondHtml(<<<HTML
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$title}</title>
    <link rel="stylesheet" href="/installer/assets/installer.css">
</head>
<body>
<main class="shell">
    <header class="brand">
        <span class="eyebrow">Independent Installer</span>
        <h1>{$this->escape((string) ($this->config['name'] ?? 'Modular CMS'))}</h1>
        <span class="version">نسخه هسته {$version}</span>
    </header>
    {$body}
</main>
</body>
</html>
HTML);
    }

    /** @param list<array<string, mixed>> $results */
    private function dashboard(array $state, array $results, string $csrf, mixed $error, mixed $success): string
    {
        $status = $this->escape((string) ($state['status'] ?? 'not_started'));
        $items = '';
        foreach ($results as $result) {
            $items .= '<article class="check check-'.$this->escape((string) ($result['status'] ?? 'failed')).'">'
                .'<div class="check-heading"><strong>'.$this->escape((string) ($result['title'] ?? '')).'</strong><span>'.$this->escape((string) ($result['status'] ?? '')).'</span></div>'
                .'<p>'.$this->escape((string) ($result['description'] ?? '')).'</p>'
                .'<small>'.$this->escape((string) ($result['remediation'] ?? '')).'</small></article>';
        }
        $feedback = $this->feedback($error, $success);

        return <<<HTML
<section class="card">
    {$feedback}
    <div class="status-line"><span>وضعیت نصب</span><strong>{$status}</strong></div>
    <p>در این مرحله فقط بررسی محیط اجرا می‌شود. اتصال دیتابیس، ساخت مالک و نصب واقعی هنوز فعال نیستند.</p>
    <form method="post" action="/installer/diagnostics">
        <input type="hidden" name="csrf" value="{$csrf}">
        <button class="primary" type="submit">اجرای بررسی محیط</button>
    </form>
    <div class="checks">{$items}</div>
</section>
<section class="future-grid">
    <div><span>مرحله ۲</span><strong>اتصال دیتابیس</strong><small>در فاز ۳.۲</small></div>
    <div><span>مرحله ۳</span><strong>تنظیمات سایت و مالک</strong><small>در فاز ۳.۳</small></div>
    <div><span>مرحله ۴</span><strong>تکمیل نصب</strong><small>در فاز ۳.۴</small></div>
</section>
<form class="logout" method="post" action="/installer/logout">
    <input type="hidden" name="csrf" value="{$csrf}">
    <button type="submit">خروج امن</button>
</form>
HTML;
    }

    private function loginPage(string $csrf, mixed $error, mixed $success): string
    {
        return '<section class="card">'.$this->feedback($error, $success).'<h2>ورود امن به نصاب</h2><p>برای مشاهده جزئیات محیط و اجرای Diagnostics، Setup Token اپراتور را وارد کنید.</p><form method="post" action="/installer/login"><label for="setup_token">Setup Token</label><input id="setup_token" name="setup_token" type="password" autocomplete="off" required><input type="hidden" name="csrf" value="'.$csrf.'"><button class="primary" type="submit">تأیید دسترسی</button></form><p class="hint">اگر token پیکربندی نشده است، آن را خارج از مسیر عمومی با ابزار محلی تولید و فایل hash را در storage/installer قرار دهید.</p></section>';
    }

    private function feedback(mixed $error, mixed $success): string
    {
        $html = '';
        if (is_string($error) && $error !== '') {
            $html .= '<div class="notice error">'.$this->escape($error).'</div>';
        }
        if (is_string($success) && $success !== '') {
            $html .= '<div class="notice success">'.$this->escape($success).'</div>';
        }

        return $html;
    }

    private function securityHeaders(): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    }

    private function redirect(string $location): never
    {
        header('Location: '.$location, true, 303);
        exit;
    }

    private function respond(string $message, int $status): void
    {
        http_response_code($status);
        $this->respondHtml('<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>Modular CMS Installer</title></head><body><main><p>'.$this->escape($message).'</p></main></body></html>');
    }

    private function respondHtml(string $html): void
    {
        echo $html;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
