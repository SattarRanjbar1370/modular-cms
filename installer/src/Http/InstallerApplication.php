<?php

declare(strict_types=1);

namespace Installer\Http;

use Installer\Database\DatabaseConfig;
use Installer\Database\DatabasePreflight;
use Installer\Database\DatabasePreflightException;
use Installer\Database\InstallerDatabaseException;
use Installer\Database\PdoConnectionFactory;
use Installer\Diagnostics\DiagnosticResult;
use Installer\Diagnostics\DiagnosticsGate;
use Installer\Diagnostics\EnvironmentDiagnostics;
use Installer\Installation\InstallationException;
use Installer\Installation\InstallationInput;
use Installer\Installation\InstallationProvisioner;
use Installer\Installation\InstallationResult;
use Installer\Security\AttemptLimiter;
use Installer\Security\InstallationLock;
use Installer\Security\SessionManager;
use Installer\Security\SetupTokenStore;
use Installer\Sql\SqlRunner;
use Installer\Sql\SqlRunnerException;
use Installer\Sql\SqlVersionCatalog;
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
        private readonly DiagnosticsGate $diagnosticsGate,
        private readonly InstallationMarker $marker,
        private readonly PdoConnectionFactory $databaseFactory,
        private readonly DatabasePreflight $databasePreflight,
        private readonly SqlVersionCatalog $sqlCatalog,
        private readonly SqlRunner $sqlRunner,
        private readonly InstallationProvisioner $installation,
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
            if ($method === 'POST' && $path === '/installer/database/test') {
                $this->testDatabase();

                return;
            }
            if ($method === 'POST' && $path === '/installer/database/run') {
                $this->runDatabase();

                return;
            }
            if ($method === 'POST' && $path === '/installer/complete') {
                $this->completeInstallation();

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

    private function testDatabase(): void
    {
        if (! $this->session->authenticated()) {
            $this->redirect('/installer/');
        }
        if (! $this->session->validCsrf($_POST['csrf'] ?? null)) {
            $this->respond('درخواست امنیتی معتبر نیست.', 400);

            return;
        }
        if (! $this->secureDatabaseTransport()) {
            $this->recordDatabaseFailure('INSECURE_TRANSPORT', 'برای ارسال مشخصات دیتابیس در محیط production باید HTTPS فعال باشد.');
            $this->redirect('/installer/');
        }
        if (! $this->lock->acquire()) {
            $this->session->flash('error', 'یک عملیات دیگر در حال اجراست.');
            $this->redirect('/installer/');
        }
        try {
            $this->requireDiagnosticsReady();
            $config = $this->databaseConfigFromRequest();
            $this->session->setDatabaseSafeForm($config->safeArray());
            $pdo = $this->databaseFactory->connect($config);
            $inspection = $this->databasePreflight->inspect($pdo, $this->marker->isInstalled());
            $this->session->setDatabaseResult($inspection->toArray());
            $this->session->flash($inspection->canProceed ? 'success' : 'error', $inspection->message);
        } catch (InstallerDatabaseException $exception) {
            $this->recordDatabaseFailure($exception->errorCode(), $this->databaseMessage($exception->errorCode()));
        } catch (RuntimeException) {
            $this->recordDatabaseFailure('DB_OPERATION_FAILED', 'عملیات دیتابیس با خطای کنترل‌شده متوقف شد.');
        } finally {
            $this->lock->release();
        }
        $this->redirect('/installer/');
    }

    private function runDatabase(): void
    {
        if (! $this->session->authenticated()) {
            $this->redirect('/installer/');
        }
        if (! $this->session->validCsrf($_POST['csrf'] ?? null)) {
            $this->respond('درخواست امنیتی معتبر نیست.', 400);

            return;
        }
        if ((string) ($_POST['confirm'] ?? '') !== '1') {
            $this->respond('تأیید صریح اجرای SQL الزامی است.', 400);

            return;
        }
        if (! $this->secureDatabaseTransport()) {
            $this->recordDatabaseFailure('INSECURE_TRANSPORT', 'برای ارسال مشخصات دیتابیس در محیط production باید HTTPS فعال باشد.');
            $this->redirect('/installer/');
        }
        if (! $this->lock->acquire()) {
            $this->session->flash('error', 'یک عملیات دیگر در حال اجراست.');
            $this->redirect('/installer/');
        }
        try {
            $this->requireDiagnosticsReady();
            if ($this->marker->isInstalled()) {
                throw new SqlRunnerException('CMS_ALREADY_INSTALLED', 'The CMS installation marker is active.');
            }
            $config = $this->databaseConfigFromRequest();
            $this->session->setDatabaseSafeForm($config->safeArray());
            $pdo = $this->databaseFactory->connect($config);
            $run = $this->sqlRunner->run($pdo, $config);
            $result = array_merge($this->session->databaseResult(), [
                'status' => 'cms_initialized',
                'can_proceed' => false,
                'message' => 'ساختار دیتابیس با موفقیت آماده شد؛ تکمیل نصب در فاز ۳.۳ انجام می‌شود.',
                'error_code' => null,
            ], $run->toArray());
            $this->session->setDatabaseResult($result);
            $this->state->markDatabasePending();
            $this->session->flash('success', $result['message']);
        } catch (SqlRunnerException $exception) {
            $this->recordDatabaseFailure($exception->errorCode(), $this->databaseMessage($exception->errorCode()));
        } catch (InstallerDatabaseException $exception) {
            $this->recordDatabaseFailure($exception->errorCode(), $this->databaseMessage($exception->errorCode()));
        } catch (RuntimeException) {
            $this->recordDatabaseFailure('DB_OPERATION_FAILED', 'عملیات دیتابیس با خطای کنترل‌شده متوقف شد.');
        } finally {
            $this->lock->release();
        }
        $this->redirect('/installer/');
    }

    private function completeInstallation(): void
    {
        if (! $this->session->authenticated()) {
            $this->redirect('/installer/');
        }
        if (! $this->session->validCsrf($_POST['csrf'] ?? null)) {
            $this->respond('درخواست امنیتی معتبر نیست.', 400);

            return;
        }
        if ((string) ($_POST['confirm'] ?? '') !== '1') {
            $this->respond('تأیید صریح تکمیل نصب الزامی است.', 400);

            return;
        }
        if (! $this->secureDatabaseTransport()) {
            $this->recordInstallationFailure('INSECURE_TRANSPORT');
            $this->redirect('/installer/');
        }
        if (! $this->lock->acquire()) {
            $this->session->flash('error', 'یک عملیات دیگر در حال اجراست.');
            $this->redirect('/installer/');
        }
        try {
            $this->requireDiagnosticsReady();
            $database = $this->databaseConfigFromRequest();
            $input = InstallationInput::fromArray($_POST);
            $this->session->setDatabaseSafeForm($database->safeArray());
            $pdo = $this->databaseFactory->connect($database);
            $result = $this->installation->complete($pdo, $database, $input);
            $this->session->logout();
            $this->installationSuccess($result);

            return;
        } catch (InstallationException $exception) {
            $this->recordInstallationFailure($exception->errorCode());
        } catch (SqlRunnerException $exception) {
            $this->recordInstallationFailure($exception->errorCode());
        } catch (InstallerDatabaseException $exception) {
            $this->recordInstallationFailure($exception->errorCode());
        } catch (RuntimeException) {
            $this->recordInstallationFailure('INSTALLATION_FAILED');
        } finally {
            $this->lock->release();
        }
        $this->redirect('/installer/');
    }

    private function databaseConfigFromRequest(): DatabaseConfig
    {
        return DatabaseConfig::fromArray([
            'host' => $_POST['db_host'] ?? null,
            'port' => $_POST['db_port'] ?? null,
            'database' => $_POST['db_name'] ?? null,
            'username' => $_POST['db_username'] ?? null,
            'password' => $_POST['db_password'] ?? null,
        ]);
    }

    private function requireDiagnosticsReady(): void
    {
        $state = $this->state->current();
        if (! in_array(($state['status'] ?? null), ['diagnostics_passed', 'database_pending', 'installation_in_progress', 'failed'], true)
            || (int) ($state['diagnostics']['failed_required'] ?? 1) > 0) {
            throw new DatabasePreflightException('DIAGNOSTICS_REQUIRED', 'Environment diagnostics must pass before database operations.');
        }
        $results = $this->diagnosticsGate->run();
        if ($this->diagnosticsGate->ready($results)) {
            return;
        }
        $this->state->recordDiagnostics($results);
        throw new DatabasePreflightException('DIAGNOSTICS_CRITICAL_FAILED', 'Critical environment diagnostics failed.');
    }

    private function recordDatabaseFailure(string $errorCode, string $message): void
    {
        $this->session->setDatabaseResult([
            'status' => 'incompatible',
            'can_proceed' => false,
            'driver' => 'mysql',
            'server_version' => '',
            'server_type' => '',
            'charset' => '',
            'collation' => '',
            'table_count' => 0,
            'missing_permissions' => [],
            'foreign_tables' => [],
            'missing_structure' => [],
            'history' => [],
            'message' => $message,
            'error_code' => $errorCode,
        ]);
        $this->session->flash('error', $message);
    }

    private function recordInstallationFailure(string $errorCode): void
    {
        $this->state->recordFailure($errorCode);
        $this->session->flash('error', $this->installationMessage($errorCode));
    }

    private function installationMessage(string $errorCode): string
    {
        return match ($errorCode) {
            'INSTALLATION_OWNER_PASSWORD', 'INSTALLATION_OWNER_PASSWORD_CONFIRMATION' => 'رمز عبور مالک معتبر نیست یا با تکرار آن یکسان نیست.',
            'INSTALLATION_SITE_URL', 'INSTALLATION_SITE_URL_HTTPS' => 'آدرس اصلی سایت معتبر نیست؛ در محیط production استفاده از HTTPS الزامی است.',
            'INSTALLATION_ENV_EXISTS' => 'فایل تنظیمات موجود است و نصاب آن را بازنویسی نمی‌کند.',
            'INSTALLATION_ENV_WRITE_FAILED', 'INSTALLATION_ENV_VERIFY_FAILED', 'INSTALLATION_ENV_INVALID' => 'نوشتن یا بررسی فایل تنظیمات با خطای کنترل‌شده متوقف شد.',
            'INSTALLATION_OWNERSHIP_AMBIGUOUS' => 'وضعیت مالکیت دیتابیس روشن نیست؛ برای جلوگیری از تصاحب نصب قبلی عملیات متوقف شد.',
            'INSTALLATION_RECOVERY_REQUIRED', 'INSTALLATION_SCHEMA_NOT_READY' => 'وضعیت نصب برای ادامه امن آماده نیست و نیازمند بررسی recovery است.',
            'CMS_ALREADY_INSTALLED' => 'نصب قبلاً تکمیل شده و نصاب قفل است.',
            default => 'تکمیل نصب با خطای کنترل‌شده متوقف شد.',
        };
    }

    private function databaseMessage(string $errorCode): string
    {
        return match ($errorCode) {
            'INVALID_DATABASE_HOST', 'INVALID_DATABASE_PORT', 'INVALID_DATABASE_DATABASE', 'INVALID_DATABASE_USERNAME', 'INVALID_DATABASE_PASSWORD' => 'مشخصات اتصال دیتابیس معتبر نیستند.',
            'MYSQL_EXTENSION_MISSING' => 'افزونه اتصال MySQL روی PHP فعال نیست.',
            'DB_CONNECTION_FAILED' => 'اتصال به دیتابیس برقرار نشد.',
            'DB_INCOMPATIBLE' => 'نسخه، charset یا collation دیتابیس سازگار نیست.',
            'DB_PRIVILEGES_INSUFFICIENT' => 'کاربر دیتابیس مجوزهای لازم را ندارد.',
            'DB_FOREIGN_TABLES' => 'دیتابیس شامل جدول‌های نامرتبط است و برای نصب قابل استفاده نیست.',
            'DB_SCHEMA_INCOMPATIBLE' => 'ساختار جدول‌های CMS با قرارداد مورد انتظار سازگار نیست.',
            'DIAGNOSTICS_REQUIRED' => 'ابتدا Diagnostics محیط را با موفقیت اجرا کنید.',
            'DIAGNOSTICS_CRITICAL_FAILED' => 'یکی از بررسی‌های ضروری محیط شکست خورده است؛ اجرای دیتابیس متوقف شد.',
            'SQL_VERSION_MISSING', 'SQL_FILENAME_INVALID', 'SQL_VERSION_DUPLICATE' => 'فهرست SQL نسخه‌دار معتبر نیست.',
            'SQL_CHECKSUM_MISMATCH' => 'Checksum یکی از SQLهای قبلاً اجراشده تغییر کرده است.',
            'SQL_HISTORY_UNKNOWN_VERSION', 'SQL_HISTORY_INVALID_STATUS', 'SQL_HISTORY_OUT_OF_ORDER', 'SQL_HISTORY_INVALID_STATE' => 'تاریخچه اجرای SQL معتبر نیست و نیازمند بررسی recovery است.',
            'SQL_LOCK_TIMEOUT' => 'عملیات دیگری روی همین دیتابیس در حال اجراست.',
            'SQL_POSTCONDITION_FAILED', 'SQL_APPLIED_SCHEMA_MISMATCH' => 'ساختار دیتابیس پس از اجرای نسخه کامل نیست و نیازمند recovery است.',
            'CMS_ALREADY_INSTALLED' => 'نصب قبلاً تکمیل شده و عملیات نصاب قفل است.',
            default => 'عملیات دیتابیس با خطای کنترل‌شده متوقف شد.',
        };
    }

    private function secureDatabaseTransport(): bool
    {
        if (($_SERVER['HTTPS'] ?? '') === 'on' || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        $remoteAddress = strtolower(trim((string) ($_SERVER['REMOTE_ADDR'] ?? '')));
        $isLoopback = $remoteAddress === 'localhost'
            || $remoteAddress === '::1'
            || (filter_var($remoteAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($remoteAddress, '127.'));
        if (! $isLoopback) {
            return false;
        }
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/:\d+\z/', '', $host) ?? $host;

        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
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

    private function installationSuccess(InstallationResult $result): void
    {
        http_response_code(200);
        $email = $this->escape($result->ownerEmail);
        $this->respondHtml('<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Modular CMS — نصب کامل شد</title></head><body><main><h1>نصب Modular CMS کامل شد</h1><p>مالک اولیه با موفقیت ایجاد شد: <strong>'.$email.'</strong></p><p>برای ورود به هسته CMS از مسیر <code>/auth/login</code> استفاده کنید.</p></main></body></html>');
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
        $databaseForm = $authenticated ? $this->session->databaseForm() : [];
        $databaseResult = $authenticated ? $this->session->databaseResult() : [];
        $sqlVersions = $authenticated ? $this->sqlCatalog->manifest() : [];
        $title = $this->escape((string) ($this->config['name'] ?? 'Modular CMS').' Installer');
        $version = $this->escape((string) ($this->config['core_version'] ?? 'unknown'));
        $csrf = $this->escape($this->session->csrf());

        $body = $authenticated
            ? $this->dashboard($state, $results, $csrf, $error, $success, $databaseForm, $databaseResult, $sqlVersions)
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
    /** @param array<string, mixed> $databaseForm */
    /** @param array<string, mixed> $databaseResult */
    /** @param list<array{version:int,filename:string,checksum:string}> $sqlVersions */
    private function dashboard(array $state, array $results, string $csrf, mixed $error, mixed $success, array $databaseForm, array $databaseResult, array $sqlVersions): string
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
        $databaseSection = $this->databaseSection($csrf, $databaseForm, $databaseResult, $sqlVersions);
        $installationSection = $this->installationSection($csrf, $state, $databaseForm, $databaseResult);

        return <<<HTML
<section class="card">
    {$feedback}
    <div class="status-line"><span>وضعیت نصب</span><strong>{$status}</strong></div>
    <p>بررسی محیط و آماده‌سازی ساختار دیتابیس در این مرحله فعال است؛ ساخت مالک و نصب نهایی در فازهای بعدی انجام می‌شوند.</p>
    <form method="post" action="/installer/diagnostics">
        <input type="hidden" name="csrf" value="{$csrf}">
        <button class="primary" type="submit">اجرای بررسی محیط</button>
    </form>
    <div class="checks">{$items}</div>
</section>
{$databaseSection}
{$installationSection}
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

    /** @param array<string, mixed> $form */
    /** @param array<string, mixed> $result */
    /** @param list<array{version:int,filename:string,checksum:string}> $versions */
    private function databaseSection(string $csrf, array $form, array $result, array $versions): string
    {
        $host = $this->escape((string) ($form['host'] ?? '127.0.0.1'));
        $port = $this->escape((string) ($form['port'] ?? '3306'));
        $database = $this->escape((string) ($form['database'] ?? ''));
        $username = $this->escape((string) ($form['username'] ?? ''));
        $status = $this->escape((string) ($result['status'] ?? 'not_checked'));
        $message = $this->escape((string) ($result['message'] ?? 'هنوز اتصال دیتابیس بررسی نشده است.'));
        $metadata = '';
        if ($result !== []) {
            $metadata = '<div class="database-meta">'
                .'<span>نسخه: '.$this->escape((string) ($result['server_version'] ?? 'نامشخص')).'</span>'
                .'<span>نوع: '.$this->escape((string) ($result['server_type'] ?? 'نامشخص')).'</span>'
                .'<span>Charset: '.$this->escape((string) ($result['charset'] ?? 'نامشخص')).'</span>'
                .'<span>Collation: '.$this->escape((string) ($result['collation'] ?? 'نامشخص')).'</span>'
                .'<span>تعداد جدول: '.$this->escape((string) ($result['table_count'] ?? '0')).'</span>'
                .'</div>';
            $missing = array_map(fn (mixed $item): string => $this->escape((string) $item), is_array($result['missing_permissions'] ?? null) ? $result['missing_permissions'] : []);
            if ($missing !== []) {
                $metadata .= '<small>مجوزهای مفقود: '.implode('، ', $missing).'</small>';
            }
            $foreign = array_map(fn (mixed $item): string => $this->escape((string) $item), is_array($result['foreign_tables'] ?? null) ? $result['foreign_tables'] : []);
            if ($foreign !== []) {
                $metadata .= '<small>جدول‌های نامرتبط: '.implode('، ', $foreign).'</small>';
            }
            $runVersions = is_array($result['versions'] ?? null) ? $result['versions'] : [];
            if ($runVersions !== []) {
                $metadata .= '<div class="checks">';
                foreach ($runVersions as $runVersion) {
                    if (! is_array($runVersion)) {
                        continue;
                    }
                    $runStatus = (string) ($runVersion['status'] ?? '');
                    $metadata .= '<div class="check check-'.($runStatus === 'applied' ? 'passed' : 'warning').'">نسخه '.$this->escape((string) ($runVersion['version'] ?? '')).' — '.$this->escape($runStatus).'</div>';
                }
                $metadata .= '</div>';
            }
        }
        $versionItems = '';
        foreach ($versions as $version) {
            $versionItems .= '<li><strong>'.$this->escape((string) $version['version']).'</strong> — '.$this->escape($version['filename']).' <small>'.$this->escape(substr($version['checksum'], 0, 16)).'…</small></li>';
        }
        $runForm = '';
        if (($result['can_proceed'] ?? false) === true && ($result['status'] ?? '') !== 'cms_initialized') {
            $runForm = <<<HTML
<form method="post" action="/installer/database/run" class="confirm-form">
    <input type="hidden" name="csrf" value="{$csrf}">
    <input type="hidden" name="db_host" value="{$host}">
    <input type="hidden" name="db_port" value="{$port}">
    <input type="hidden" name="db_name" value="{$database}">
    <input type="hidden" name="db_username" value="{$username}">
    <label for="run_db_password">رمز عبور برای اجرای SQL را دوباره وارد کنید</label>
    <input id="run_db_password" name="db_password" type="password" autocomplete="new-password" required>
    <label><input type="checkbox" name="confirm" value="1" required> اجرای SQLهای نسخه‌دار و ایجاد/تغییر ساختار لازم را تأیید می‌کنم.</label>
    <button class="primary" type="submit">اجرای نسخه‌های SQL</button>
</form>
HTML;
        }

        return <<<HTML
<section class="card database-card">
    <h2>مرحله ۲ — اتصال دیتابیس و SQL نسخه‌دار</h2>
    <p>رمز عبور فقط در همین درخواست استفاده می‌شود و در session، state، log یا URL ذخیره نمی‌شود. در محیط production اتصال نصاب فقط با HTTPS مجاز است.</p>
    <form method="post" action="/installer/database/test">
        <input type="hidden" name="csrf" value="{$csrf}">
        <label for="db_host">Database Host</label>
        <input id="db_host" name="db_host" value="{$host}" autocomplete="off" required>
        <label for="db_port">Database Port</label>
        <input id="db_port" name="db_port" value="{$port}" inputmode="numeric" required>
        <label for="db_name">Database Name</label>
        <input id="db_name" name="db_name" value="{$database}" autocomplete="off" required>
        <label for="db_username">Database Username</label>
        <input id="db_username" name="db_username" value="{$username}" autocomplete="username" required>
        <label for="db_password">Database Password</label>
        <input id="db_password" name="db_password" type="password" autocomplete="new-password" required>
        <button class="primary" type="submit">آزمایش اتصال و Preflight</button>
    </form>
    <div class="status-line"><span>وضعیت دیتابیس</span><strong>{$status}</strong></div>
    <p>{$message}</p>
    {$metadata}
    {$runForm}
    <h3>SQLهای مورد اعتماد پروژه</h3>
    <ul class="sql-list">{$versionItems}</ul>
</section>
HTML;
    }

    /** @param array<string, mixed> $state */
    /** @param array<string, mixed> $form */
    /** @param array<string, mixed> $result */
    private function installationSection(string $csrf, array $state, array $form, array $result): string
    {
        if (($result['status'] ?? '') !== 'cms_initialized' && ! in_array(($state['status'] ?? ''), ['database_pending', 'installation_in_progress', 'failed'], true)) {
            return '';
        }
        $host = $this->escape((string) ($form['host'] ?? '127.0.0.1'));
        $port = $this->escape((string) ($form['port'] ?? '3306'));
        $database = $this->escape((string) ($form['database'] ?? ''));
        $username = $this->escape((string) ($form['username'] ?? ''));

        return <<<HTML
<section class="card installation-card">
    <h2>مرحله ۳ — تنظیمات سایت و مالک اولیه</h2>
    <p>این مرحله فایل تنظیمات production، مالک اولیه و داده‌های پایه CMS را ایجاد می‌کند. رمز دیتابیس و رمز مالک فقط در همین درخواست استفاده می‌شوند.</p>
    <form method="post" action="/installer/complete">
        <input type="hidden" name="csrf" value="{$csrf}">
        <input type="hidden" name="db_host" value="{$host}">
        <input type="hidden" name="db_port" value="{$port}">
        <input type="hidden" name="db_name" value="{$database}">
        <input type="hidden" name="db_username" value="{$username}">
        <label for="install_db_password">رمز دیتابیس</label>
        <input id="install_db_password" name="db_password" type="password" autocomplete="new-password" required>
        <label for="site_name">نام سایت</label>
        <input id="site_name" name="site_name" maxlength="255" required>
        <label for="site_url">آدرس اصلی سایت</label>
        <input id="site_url" name="site_url" type="url" placeholder="https://example.com" required>
        <label for="locale">زبان پیش‌فرض</label>
        <input id="locale" name="locale" value="fa" maxlength="20" required>
        <label for="timezone">منطقه زمانی</label>
        <input id="timezone" name="timezone" value="Asia/Tehran" required>
        <label for="owner_name">نام مالک</label>
        <input id="owner_name" name="owner_name" maxlength="255" required>
        <label for="owner_email">ایمیل مالک</label>
        <input id="owner_email" name="owner_email" type="email" maxlength="255" autocomplete="email" required>
        <label for="owner_password">رمز عبور مالک</label>
        <input id="owner_password" name="owner_password" type="password" minlength="12" autocomplete="new-password" required>
        <label for="owner_password_confirmation">تکرار رمز عبور مالک</label>
        <input id="owner_password_confirmation" name="owner_password_confirmation" type="password" minlength="12" autocomplete="new-password" required>
        <label><input type="checkbox" name="confirm" value="1" required> ایجاد تنظیمات production، مالک اولیه و تکمیل نصب را تأیید می‌کنم.</label>
        <button class="primary" type="submit">تکمیل نصب</button>
    </form>
</section>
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
