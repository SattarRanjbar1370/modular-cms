<?php

declare(strict_types=1);

namespace Installer\Installation;

use Installer\Database\DatabaseConfig;
use Installer\Support\Paths;

final class EnvironmentFileWriter
{
    public function __construct(private readonly Paths $paths) {}

    public function create(DatabaseConfig $database, InstallationInput $input): string
    {
        $file = $this->paths->environmentFile();
        if (is_link($file) || file_exists($file)) {
            throw new InstallationException('INSTALLATION_ENV_EXISTS', 'An existing environment file will not be overwritten.');
        }
        if (is_link($this->paths->projectRoot())) {
            throw new InstallationException('INSTALLATION_PATH_INVALID', 'The project root cannot be symlinked.');
        }
        $appKey = 'base64:'.base64_encode(random_bytes(32));
        $content = $this->content($database, $input, $appKey);
        $temporary = tempnam($this->paths->projectRoot(), '.env-');
        if ($temporary === false) {
            throw new InstallationException('INSTALLATION_ENV_WRITE_FAILED', 'The environment file cannot be created.');
        }
        try {
            chmod($temporary, 0600);
            if (file_put_contents($temporary, $content, LOCK_EX) === false || ! rename($temporary, $file)) {
                throw new InstallationException('INSTALLATION_ENV_WRITE_FAILED', 'The environment file cannot be committed atomically.');
            }
            chmod($file, 0600);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        $hash = hash_file('sha256', $file);
        if (! is_string($hash)) {
            throw new InstallationException('INSTALLATION_ENV_VERIFY_FAILED', 'The environment file could not be verified.');
        }

        return $hash;
    }

    public function assertMatches(string $expectedHash, DatabaseConfig $database, InstallationInput $input): void
    {
        $file = $this->paths->environmentFile();
        if (is_link($file) || ! is_file($file)) {
            throw new InstallationException('INSTALLATION_ENV_RECOVERY_FAILED', 'The generated environment file is unavailable.');
        }
        $actualHash = hash_file('sha256', $file);
        if (! is_string($actualHash) || ! hash_equals($expectedHash, $actualHash)) {
            throw new InstallationException('INSTALLATION_ENV_RECOVERY_FAILED', 'The generated environment file was changed.');
        }
        $values = $this->parse($file);
        $expected = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_URL' => $input->siteUrl,
            'APP_TIMEZONE' => $input->timezone,
            'APP_LOCALE' => $input->locale,
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $database->host,
            'DB_PORT' => (string) $database->port,
            'DB_DATABASE' => $database->database,
            'DB_USERNAME' => $database->username,
            'DB_PASSWORD' => $database->password,
        ];
        foreach ($expected as $key => $value) {
            if (($values[$key] ?? null) !== $value) {
                throw new InstallationException('INSTALLATION_ENV_RECOVERY_FAILED', 'The generated environment file is inconsistent.');
            }
        }
        $key = (string) ($values['APP_KEY'] ?? '');
        $decodedKey = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : false;
        if (! is_string($decodedKey) || strlen($decodedKey) !== 32) {
            throw new InstallationException('INSTALLATION_ENV_INVALID', 'The generated APP_KEY is invalid.');
        }
    }

    private function content(DatabaseConfig $database, InstallationInput $input, string $appKey): string
    {
        $values = [
            'APP_NAME' => $input->siteName,
            'APP_ENV' => 'production',
            'APP_KEY' => $appKey,
            'APP_DEBUG' => 'false',
            'APP_URL' => $input->siteUrl,
            'APP_TIMEZONE' => $input->timezone,
            'APP_LOCALE' => $input->locale,
            'APP_FALLBACK_LOCALE' => 'en',
            'APP_FAKER_LOCALE' => $input->locale === 'fa' ? 'fa_IR' : 'en_US',
            'LOG_CHANNEL' => 'stack',
            'LOG_LEVEL' => 'warning',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $database->host,
            'DB_PORT' => (string) $database->port,
            'DB_DATABASE' => $database->database,
            'DB_USERNAME' => $database->username,
            'DB_PASSWORD' => $database->password,
            'SESSION_DRIVER' => 'file',
            'SESSION_LIFETIME' => '120',
            'CACHE_STORE' => 'file',
            'QUEUE_CONNECTION' => 'sync',
            'CMS_INSTALLER_ENABLED' => 'false',
            'CMS_UPDATE_CHANNEL' => 'stable',
            'CMS_RELEASE_PUBLIC_KEY' => '',
            'CMS_UPDATE_API_KEY_HASH' => '',
            'CMS_BACKUP_PATH' => 'storage/app/backups',
        ];

        $lines = [];
        foreach ($values as $key => $value) {
            $lines[] = $key.'='.$this->quote($value);
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    private function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"', '$', '`'], ['\\\\', '\\"', '\\$', '\\`'], $value).'"';
    }

    /** @return array<string, string> */
    private function parse(string $file): array
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new InstallationException('INSTALLATION_ENV_INVALID', 'The environment file cannot be read.');
        }
        $values = [];
        foreach ($lines as $line) {
            if (trim($line) === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            if (preg_match('/\A([A-Z0-9_]+)=(.*)\z/', $line, $matches) !== 1) {
                throw new InstallationException('INSTALLATION_ENV_INVALID', 'The generated environment file has invalid syntax.');
            }
            $values[$matches[1]] = $this->unquote($matches[2]);
        }

        return $values;
    }

    private function unquote(string $value): string
    {
        if (strlen($value) >= 2 && $value[0] === '"' && $value[strlen($value) - 1] === '"') {
            $value = substr($value, 1, -1);

            return str_replace(['\\"', '\\\\', '\\$', '\\`'], ['"', '\\', '$', '`'], $value);
        }

        return $value;
    }
}
