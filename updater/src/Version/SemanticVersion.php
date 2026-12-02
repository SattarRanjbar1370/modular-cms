<?php

declare(strict_types=1);

namespace Updater\Version;

use InvalidArgumentException;

final class SemanticVersion
{
    /** @var list<string> */
    private array $preRelease;

    public function __construct(public readonly string $value)
    {
        if (! preg_match('/^(0|[1-9]\\d*)\\.(0|[1-9]\\d*)\\.(0|[1-9]\\d*)(?:-([0-9A-Za-z-]+(?:\\.[0-9A-Za-z-]+)*))?(?:\\+([0-9A-Za-z-]+(?:\\.[0-9A-Za-z-]+)*))?$/', $value, $matches)) {
            throw new InvalidArgumentException("Invalid semantic version: {$value}");
        }

        $this->preRelease = isset($matches[4]) && $matches[4] !== '' ? explode('.', $matches[4]) : [];
    }

    public static function fromString(string $value): self
    {
        return new self(trim($value));
    }

    public static function isValidConstraint(string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '') {
            return false;
        }

        foreach (preg_split('/\\s*\\|\\|\\s*/', $constraint) ?: [] as $alternative) {
            foreach (preg_split('/[\\s,]+/', trim($alternative)) ?: [] as $token) {
                if ($token !== '' && ! self::validConstraintToken($token)) {
                    return false;
                }
            }
        }

        return true;
    }

    public function compare(self $other): int
    {
        foreach ([$this->major(), $this->minor(), $this->patch()] as $index => $left) {
            $right = [$other->major(), $other->minor(), $other->patch()][$index];
            if ($left !== $right) {
                return $left <=> $right;
            }
        }

        if ($this->preRelease === [] && $other->preRelease !== []) {
            return 1;
        }
        if ($this->preRelease !== [] && $other->preRelease === []) {
            return -1;
        }
        $length = max(count($this->preRelease), count($other->preRelease));
        for ($index = 0; $index < $length; $index++) {
            if (! array_key_exists($index, $this->preRelease)) {
                return -1;
            }
            if (! array_key_exists($index, $other->preRelease)) {
                return 1;
            }
            $left = $this->preRelease[$index];
            $right = $other->preRelease[$index];
            if ($left === $right) {
                continue;
            }
            if (ctype_digit($left) && ctype_digit($right)) {
                return ((int) $left) <=> ((int) $right);
            }
            if (ctype_digit($left)) {
                return -1;
            }
            if (ctype_digit($right)) {
                return 1;
            }

            return $left <=> $right;
        }

        return 0;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->compare($other) > 0;
    }

    public function satisfies(string $constraint): bool
    {
        foreach (preg_split('/\\s*\\|\\|\\s*/', trim($constraint)) ?: [] as $alternative) {
            $tokens = preg_split('/[\\s,]+/', trim($alternative)) ?: [];
            if ($tokens === [''] || $tokens === []) {
                return true;
            }
            $matches = true;
            foreach ($tokens as $token) {
                if ($token !== '' && ! $this->matchesToken($token)) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    public function major(): int
    {
        return (int) explode('.', $this->value, 2)[0];
    }

    public function minor(): int
    {
        return (int) explode('.', explode('-', $this->value, 2)[0], 3)[1];
    }

    public function patch(): int
    {
        return (int) explode('.', explode('-', $this->value, 2)[0])[2];
    }

    private static function validConstraintToken(string $token): bool
    {
        if ($token === '*' || strtolower($token) === 'x') {
            return true;
        }
        if (in_array($token[0] ?? '', ['^', '~', '>', '<', '='], true)) {
            return self::validConstraintToken(substr($token, 1));
        }
        if (str_contains($token, '*') || stripos($token, 'x') !== false) {
            return preg_match('/^(?:0|[1-9]\\d*)(?:\\.(?:0|[1-9]\\d*|x|X|\\*))?(?:\\.(?:0|[1-9]\\d*|x|X|\\*))?$/', $token) === 1;
        }
        if (preg_match('/^\\d+\\.\\d+$/', $token) === 1) {
            return true;
        }

        try {
            new self($token);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function matchesToken(string $token): bool
    {
        if ($token === '*' || strtolower($token) === 'x') {
            return true;
        }
        if ($token[0] === '^') {
            $base = self::fromConstraintVersion(substr($token, 1));
            $upper = $base->major() > 0
                ? new self(($base->major() + 1).'.0.0')
                : ($base->minor() > 0 ? new self('0.'.($base->minor() + 1).'.0') : new self('0.0.'.($base->patch() + 1)));

            return $this->compare($base) >= 0 && $this->compare($upper) < 0;
        }
        if ($token[0] === '~') {
            $base = self::fromConstraintVersion(substr($token, 1));
            $upper = new self($base->major().'.'.($base->minor() + 1).'.0');

            return $this->compare($base) >= 0 && $this->compare($upper) < 0;
        }
        if (preg_match('/^(>=|<=|>|<|=)(.+)$/', $token, $matches) === 1) {
            $comparison = $this->compare(self::fromConstraintVersion($matches[2]));

            return match ($matches[1]) {
                '>=' => $comparison >= 0,
                '<=' => $comparison <= 0,
                '>' => $comparison > 0,
                '<' => $comparison < 0,
                default => $comparison === 0,
            };
        }
        if (str_contains($token, '*') || stripos($token, 'x') !== false || preg_match('/^\\d+\\.\\d+$/', $token) === 1) {
            $parts = explode('.', $token);
            if ((int) $parts[0] !== $this->major()) {
                return false;
            }
            if (isset($parts[1]) && ! in_array(strtolower($parts[1]), ['x', '*'], true) && (int) $parts[1] !== $this->minor()) {
                return false;
            }
            if (isset($parts[2]) && ! in_array(strtolower($parts[2]), ['x', '*'], true) && (int) $parts[2] !== $this->patch()) {
                return false;
            }

            return true;
        }

        return $this->compare(self::fromConstraintVersion($token)) === 0;
    }

    private static function fromConstraintVersion(string $value): self
    {
        $parts = explode('.', explode('-', trim($value), 2)[0]);
        while (count($parts) < 3) {
            $parts[] = '0';
        }

        return new self(implode('.', array_slice($parts, 0, 3)).(str_contains($value, '-') ? '-'.explode('-', $value, 2)[1] : ''));
    }
}
