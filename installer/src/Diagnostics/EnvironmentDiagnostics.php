<?php

declare(strict_types=1);

namespace Installer\Diagnostics;

use Installer\Support\DocumentRootResolver;
use Installer\Support\Paths;
use RuntimeException;

final class EnvironmentDiagnostics
{
    /** @param array<string, mixed> $config */
    public function __construct(private readonly Paths $paths, private readonly array $config) {}

    /** @return list<DiagnosticResult> */
    public function run(): array
    {
        return [
            $this->phpVersion(),
            $this->extensions(),
            $this->crypto(),
            $this->filesystem(),
            $this->documentRoot(),
            $this->publicExposure(),
            $this->limits(),
            $this->sharedHost(),
            $this->databaseDeferred(),
        ];
    }

    private function phpVersion(): DiagnosticResult
    {
        $minimum = (string) ($this->config['minimum_php'] ?? '8.3.0');
        $passed = version_compare(PHP_VERSION, $minimum, '>=');

        return $this->result('php.version', 'نسخه PHP', 'نسخه PHP باید با حداقل نسخه هسته سازگار باشد.', $passed ? 'passed' : 'failed', 'critical', "PHP {$minimum} یا جدیدتر نصب کنید.", ['current' => PHP_VERSION, 'minimum' => $minimum]);
    }

    private function extensions(): DiagnosticResult
    {
        $required = ['pdo', 'pdo_mysql', 'openssl', 'dom', 'libxml', 'mbstring', 'fileinfo', 'xml', 'session'];
        $recommended = ['curl', 'zip'];
        $missing = array_values(array_filter($required, static fn (string $extension): bool => ! extension_loaded($extension)));
        $missingRecommended = array_values(array_filter($recommended, static fn (string $extension): bool => ! extension_loaded($extension)));
        $status = $missing === [] ? 'passed' : 'failed';

        return $this->result('php.extensions', 'افزونه‌های PHP', 'افزونه‌های ضروری و توصیه‌شده برای اجرای هسته و نصاب بررسی می‌شوند.', $status, 'critical', $missing === [] ? 'افزونه‌های ضروری موجود هستند.' : 'افزونه‌های ضروری را در PHP فعال کنید.', ['required_missing' => $missing, 'recommended_missing' => $missingRecommended]);
    }

    private function crypto(): DiagnosticResult
    {
        $functions = ['random_bytes', 'random_int', 'hash_hmac', 'password_hash', 'password_verify'];
        $missing = array_values(array_filter($functions, static fn (string $function): bool => ! function_exists($function)));

        return $this->result('php.crypto', 'رمزنگاری و تصادفی امن', 'توابع رمزنگاری و تولید مقدار تصادفی امن باید در دسترس باشند.', $missing === [] ? 'passed' : 'failed', 'critical', 'افزونه OpenSSL و توابع استاندارد رمزنگاری PHP را فعال کنید.', ['missing_functions' => $missing]);
    }

    private function filesystem(): DiagnosticResult
    {
        try {
            $directory = $this->paths->ensureStateDirectory();
            $temporary = tempnam($directory, '.diagnostic-');
            if ($temporary === false) {
                throw new RuntimeException('temporary file unavailable');
            }
            $probe = $temporary.'.committed';
            try {
                if (file_put_contents($temporary, 'installer-diagnostic') === false || ! rename($temporary, $probe)) {
                    throw new RuntimeException('atomic write unavailable');
                }
            } finally {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
                if (is_file($probe)) {
                    unlink($probe);
                }
            }
            $free = disk_free_space($directory);

            return $this->result('filesystem.state', 'مسیر وضعیت و نوشتن اتمیک', 'مسیر خارج از public برای state، session و lock باید قابل نوشتن باشد.', $free === false || $free < 20 * 1024 * 1024 ? 'warning' : 'passed', 'critical', 'دسترسی نوشتن محدود و امن برای storage/installer ایجاد کنید.', ['path' => $directory, 'free_bytes' => $free === false ? null : (int) $free]);
        } catch (RuntimeException $exception) {
            return $this->result('filesystem.state', 'مسیر وضعیت و نوشتن اتمیک', 'مسیر خارج از public برای state، session و lock باید قابل نوشتن باشد.', 'failed', 'critical', 'مسیر state را خارج از document root و با دسترسی محدود ایجاد کنید.', ['reason' => $exception->getMessage()]);
        }
    }

    private function documentRoot(): DiagnosticResult
    {
        if (PHP_SAPI === 'cli' && ! isset($_SERVER['HTTP_HOST'])) {
            return $this->result('filesystem.document_root', 'Document Root', 'Document Root واقعی در محیط وب بررسی می‌شود.', 'skipped', 'info', 'این بررسی را از طریق وب اجرا کنید.');
        }
        try {
            $resolver = new DocumentRootResolver($this->paths);
            $documentRoot = $resolver->resolve();
            $supported = $resolver->isSupportedPublicRoot($documentRoot);
        } catch (RuntimeException) {
            return $this->result('filesystem.document_root', 'Document Root', 'Document Root واقعی در محیط وب بررسی می‌شود.', 'failed', 'critical', 'Document Root را روی public/ یا public_html/ تنظیم کنید و کد داخلی را خارج از آن نگه دارید.');
        }

        return $this->result('filesystem.document_root', 'Document Root', 'Document Root واقعی باید public/ یا ساختار مستقل public_html باشد.', $supported ? 'passed' : 'failed', 'critical', 'Document Root را روی public/ یا public_html/ تنظیم کنید و کد داخلی را خارج از آن نگه دارید.', ['document_root' => $documentRoot, 'project_root' => $this->paths->projectRoot()]);
    }

    private function publicExposure(): DiagnosticResult
    {
        $public = $this->paths->publicRoot();
        try {
            $public = (new DocumentRootResolver($this->paths))->resolve();
        } catch (RuntimeException) {
            // The document-root diagnostic reports the primary failure.
        }
        $sensitive = ['.env', 'app', 'bootstrap', 'config', 'database', 'storage', 'vendor'];
        $exposed = array_values(array_filter($sensitive, static fn (string $path): bool => file_exists($public.DIRECTORY_SEPARATOR.$path) || is_link($public.DIRECTORY_SEPARATOR.$path)));

        if (is_dir($public)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($public, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (! $file instanceof \SplFileInfo || ! $file->isLink()) {
                    continue;
                }
                $relative = ltrim(str_replace($public, '', $file->getPathname()), DIRECTORY_SEPARATOR);
                $exposed[] = 'symlink:'.$relative;
            }
        }

        $installerEntry = $public.DIRECTORY_SEPARATOR.'installer';
        if (is_dir($installerEntry)) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($installerEntry, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
                    continue;
                }
                $relative = ltrim(str_replace($installerEntry, '', $file->getPathname()), DIRECTORY_SEPARATOR);
                if ($relative === 'index.php' || ! str_ends_with(strtolower($relative), '.php')) {
                    continue;
                }
                $exposed[] = 'installer/'.$relative;
            }
        }

        return $this->result('filesystem.public_exposure', 'حفاظت مسیر عمومی', 'فایل‌های هسته، state و secret نباید در public قابل دسترسی باشند.', $exposed === [] ? 'passed' : 'failed', 'critical', 'فایل‌های داخلی را خارج از Document Root قرار دهید و فقط Entry Point عمومی را نگه دارید.', ['exposed_paths' => $exposed]);
    }

    private function limits(): DiagnosticResult
    {
        $memory = $this->parseBytes((string) ini_get('memory_limit'));
        $upload = $this->parseBytes((string) ini_get('upload_max_filesize'));
        $post = $this->parseBytes((string) ini_get('post_max_size'));
        $maxExecution = (int) ini_get('max_execution_time');
        $openBasedir = (string) ini_get('open_basedir');
        $warnings = [];
        if ($memory !== -1 && $memory < 128 * 1024 * 1024) {
            $warnings[] = 'memory_limit';
        }
        if ($maxExecution > 0 && $maxExecution < 30) {
            $warnings[] = 'max_execution_time';
        }
        if ($upload !== -1 && $upload < 8 * 1024 * 1024) {
            $warnings[] = 'upload_max_filesize';
        }
        if ($post !== -1 && $post < 8 * 1024 * 1024) {
            $warnings[] = 'post_max_size';
        }
        if ($openBasedir !== '') {
            $warnings[] = 'open_basedir';
        }

        return $this->result('php.limits', 'محدودیت‌های PHP', 'Memory، زمان اجرا، upload، post size و open_basedir بررسی می‌شوند.', $warnings === [] ? 'passed' : 'warning', 'recommended', 'محدودیت‌های PHP را با نیازمندی‌های هاست هماهنگ کنید؛ open_basedir در صورت پوشش مسیرهای پروژه قابل قبول است.', ['warnings' => $warnings, 'memory_limit' => ini_get('memory_limit'), 'max_execution_time' => $maxExecution, 'upload_max_filesize' => ini_get('upload_max_filesize'), 'post_max_size' => ini_get('post_max_size'), 'open_basedir_configured' => $openBasedir !== '']);
    }

    private function sharedHost(): DiagnosticResult
    {
        return $this->result('host.shared', 'سازگاری هاست اشتراکی', 'نصاب نباید به SSH، Composer، Node.js یا Artisan وابسته باشد.', 'passed', 'info', 'هیچ اقدام اضافی لازم نیست؛ این ابزارها در این مرحله پیش‌نیاز نیستند.', ['ssh' => 'not_required', 'composer' => 'not_required', 'node' => 'not_required', 'artisan' => 'not_required']);
    }

    private function databaseDeferred(): DiagnosticResult
    {
        return $this->result('database.deferred', 'اتصال دیتابیس', 'اتصال و تغییر دیتابیس در فاز ۳.۱ عمداً اجرا نمی‌شود.', 'skipped', 'info', 'در فاز ۳.۲ با تأیید کاربر اجرا خواهد شد.');
    }

    /** @param array<string, scalar|array|null> $details */
    private function result(string $id, string $title, string $description, string $status, string $importance, string $remediation, array $details = []): DiagnosticResult
    {
        return new DiagnosticResult($id, $title, $description, $status, $importance, $remediation, $details);
    }

    private function parseBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (float) $value;
        $unit = strtolower(substr($value, -1));
        $multiplier = match ($unit) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };

        return (int) ($number * $multiplier);
    }
}
