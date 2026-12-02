<?php

declare(strict_types=1);

namespace Installer\Database;

final class DatabaseConfig
{
    private function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $database,
        public readonly string $username,
        public readonly string $password,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $host = self::text($input['host'] ?? null, 'host', 253);
        if (filter_var($host, FILTER_VALIDATE_IP) === false && preg_match('/\A[a-zA-Z0-9](?:[a-zA-Z0-9.-]{0,251}[a-zA-Z0-9])?\z/', $host) !== 1) {
            throw new DatabaseInputException('INVALID_DATABASE_HOST', 'Database host is invalid.');
        }

        $port = filter_var($input['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            throw new DatabaseInputException('INVALID_DATABASE_PORT', 'Database port is invalid.');
        }

        $database = self::identifier($input['database'] ?? null, 'database');
        $username = self::identifier($input['username'] ?? null, 'username');
        $password = $input['password'] ?? null;
        if (! is_string($password) || $password === '' || strlen($password) > 512 || str_contains($password, "\0")) {
            throw new DatabaseInputException('INVALID_DATABASE_PASSWORD', 'Database password is invalid.');
        }

        return new self($host, (int) $port, $database, $username, $password);
    }

    /** @return array{host:string,port:int,database:string,username:string} */
    public function safeArray(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'database' => $this->database,
            'username' => $this->username,
        ];
    }

    public function dsn(): string
    {
        return sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $this->host, $this->port, $this->database);
    }

    public function lockName(): string
    {
        return 'modular_cms_sql_runner_'.substr(hash('sha256', $this->database), 0, 24);
    }

    private static function text(mixed $value, string $field, int $maxLength): string
    {
        if (! is_string($value) || trim($value) === '' || strlen($value) > $maxLength || str_contains($value, "\0")) {
            throw new DatabaseInputException('INVALID_DATABASE_'.strtoupper($field), 'Database connection input is invalid.');
        }

        return trim($value);
    }

    private static function identifier(mixed $value, string $field): string
    {
        $value = self::text($value, $field, 64);
        if (preg_match('/\A[A-Za-z0-9_]+\z/', $value) !== 1) {
            throw new DatabaseInputException('INVALID_DATABASE_'.strtoupper($field), 'Database connection input is invalid.');
        }

        return $value;
    }
}
