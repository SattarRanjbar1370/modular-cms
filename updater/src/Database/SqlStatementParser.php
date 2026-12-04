<?php

declare(strict_types=1);

namespace Updater\Database;

final class SqlStatementParser
{
    /** @return \Generator<int, string, void, void> */
    public static function stream(mixed $input): \Generator
    {
        if (! is_resource($input)) {
            throw new \RuntimeException('The SQL backup stream is invalid.');
        }
        $buffer = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $firstChunk = true;
        $pending = '';

        while (! feof($input)) {
            $chunk = fread($input, 8192);
            if ($chunk === false) {
                throw new \RuntimeException('The SQL backup stream could not be read.');
            }
            if ($firstChunk) {
                $chunk = preg_replace('/^\xEF\xBB\xBF/', '', $chunk) ?? $chunk;
                $firstChunk = false;
            }
            if ($pending !== '') {
                $chunk = $pending.$chunk;
                $pending = '';
            }
            $length = strlen($chunk);
            for ($index = 0; $index < $length; $index++) {
                $character = $chunk[$index];
                $next = $index + 1 < $length ? $chunk[$index + 1] : '';
                if ($index === $length - 1 && ! $lineComment && ! $blockComment && $quote === null && ($character === '-' || $character === '/')) {
                    $pending = $character;

                    continue;
                }
                if ($index === $length - 1 && $blockComment && $character === '*') {
                    $pending = $character;

                    continue;
                }
                if ($lineComment) {
                    if ($character === "\n") {
                        $lineComment = false;
                    }

                    continue;
                }
                if ($blockComment) {
                    if ($character === '*' && $next === '/') {
                        $blockComment = false;
                        $index++;
                    }

                    continue;
                }
                if ($quote !== null) {
                    $buffer .= $character;
                    if ($character === '\\' && $index + 1 < $length) {
                        $buffer .= $chunk[++$index];

                        continue;
                    }
                    if ($character === $quote) {
                        if ($next === $quote) {
                            $buffer .= $chunk[++$index];
                        } else {
                            $quote = null;
                        }
                    }

                    continue;
                }
                if ($character === '-' && $next === '-' && ($index + 2 >= $length || ctype_space($chunk[$index + 2]))) {
                    $lineComment = true;
                    $index++;

                    continue;
                }
                if ($character === '#') {
                    $lineComment = true;

                    continue;
                }
                if ($character === '/' && $next === '*') {
                    $blockComment = true;
                    $index++;

                    continue;
                }
                if ($character === "'" || $character === '"' || $character === '`') {
                    $quote = $character;
                    $buffer .= $character;

                    continue;
                }
                if ($character === ';') {
                    $statement = trim($buffer);
                    if ($statement !== '') {
                        yield $statement;
                    }
                    $buffer = '';

                    continue;
                }
                $buffer .= $character;
            }
        }
        if ($pending !== '' && ! $lineComment && ! $blockComment) {
            $buffer .= $pending;
        }
        $statement = trim($buffer);
        if ($statement !== '') {
            yield $statement;
        }
    }

    /** @return list<string> */
    public static function split(string $sql): array
    {
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;
        $statements = [];
        $buffer = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $length = strlen($sql);
        for ($index = 0; $index < $length; $index++) {
            $character = $sql[$index];
            $next = $index + 1 < $length ? $sql[$index + 1] : '';
            if ($lineComment) {
                if ($character === "\n") {
                    $lineComment = false;
                }

                continue;
            }
            if ($blockComment) {
                if ($character === '*' && $next === '/') {
                    $blockComment = false;
                    $index++;
                }

                continue;
            }
            if ($quote !== null) {
                $buffer .= $character;
                if ($character === '\\' && $index + 1 < $length) {
                    $buffer .= $sql[++$index];

                    continue;
                }
                if ($character === $quote) {
                    if ($next === $quote) {
                        $buffer .= $sql[++$index];
                    } else {
                        $quote = null;
                    }
                }

                continue;
            }
            if ($character === '-' && $next === '-' && ($index + 2 >= $length || ctype_space($sql[$index + 2]))) {
                $lineComment = true;
                $index++;

                continue;
            }
            if ($character === '#') {
                $lineComment = true;

                continue;
            }
            if ($character === '/' && $next === '*') {
                $blockComment = true;
                $index++;

                continue;
            }
            if ($character === "'" || $character === '"' || $character === '`') {
                $quote = $character;
                $buffer .= $character;

                continue;
            }
            if ($character === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';

                continue;
            }
            $buffer .= $character;
        }
        $statement = trim($buffer);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }
}
