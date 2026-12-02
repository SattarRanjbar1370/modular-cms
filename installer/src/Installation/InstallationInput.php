<?php

declare(strict_types=1);

namespace Installer\Installation;

use DateTimeZone;

final class InstallationInput
{
    private function __construct(
        public readonly string $siteName,
        public readonly string $siteUrl,
        public readonly string $locale,
        public readonly string $timezone,
        public readonly string $ownerName,
        public readonly string $ownerEmail,
        public readonly string $ownerPassword,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $siteName = self::text($input['site_name'] ?? null, 'INSTALLATION_SITE_NAME', 255);
        $siteUrl = self::url($input['site_url'] ?? null);
        $locale = self::locale($input['locale'] ?? null);
        $timezone = self::timezone($input['timezone'] ?? null);
        $ownerName = self::text($input['owner_name'] ?? null, 'INSTALLATION_OWNER_NAME', 255);
        $ownerEmail = self::email($input['owner_email'] ?? null);
        $password = $input['owner_password'] ?? null;
        $confirmation = $input['owner_password_confirmation'] ?? null;
        if (! is_string($password) || strlen($password) < 12 || strlen($password) > 512 || str_contains($password, "\0")) {
            throw new InstallationException('INSTALLATION_OWNER_PASSWORD', 'The owner password is invalid.');
        }
        if (! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            throw new InstallationException('INSTALLATION_OWNER_PASSWORD_CONFIRMATION', 'The owner passwords do not match.');
        }

        return new self($siteName, $siteUrl, $locale, $timezone, $ownerName, $ownerEmail, $password);
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            'site_name' => $this->siteName,
            'site_url' => $this->siteUrl,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'owner_name' => $this->ownerName,
            'owner_email' => $this->ownerEmail,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private static function text(mixed $value, string $code, int $maxLength): string
    {
        if (! is_string($value) || trim($value) === '' || strlen($value) > $maxLength || str_contains($value, "\0") || preg_match('/[\r\n]/', $value) === 1) {
            throw new InstallationException($code, 'An installation text field is invalid.');
        }

        return trim($value);
    }

    private static function url(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > 2048 || str_contains($value, "\0")) {
            throw new InstallationException('INSTALLATION_SITE_URL', 'The site URL is invalid.');
        }
        $value = trim($value);
        $parts = parse_url($value);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw new InstallationException('INSTALLATION_SITE_URL', 'The site URL is invalid.');
        }
        if ($scheme !== 'https' && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            throw new InstallationException('INSTALLATION_SITE_URL_HTTPS', 'Production site URLs must use HTTPS.');
        }

        return rtrim($value, '/');
    }

    private static function locale(mixed $value): string
    {
        if (! is_string($value) || preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{1,19}\z/', trim($value)) !== 1) {
            throw new InstallationException('INSTALLATION_LOCALE', 'The default locale is invalid.');
        }

        return trim($value);
    }

    private static function timezone(mixed $value): string
    {
        if (! is_string($value) || ! in_array(trim($value), DateTimeZone::listIdentifiers(), true)) {
            throw new InstallationException('INSTALLATION_TIMEZONE', 'The timezone is invalid.');
        }

        return trim($value);
    }

    private static function email(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > 255 || filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
            throw new InstallationException('INSTALLATION_OWNER_EMAIL', 'The owner email is invalid.');
        }

        return strtolower(trim($value));
    }
}
