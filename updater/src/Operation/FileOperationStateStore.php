<?php

declare(strict_types=1);

namespace Updater\Operation;

use JsonException;
use RuntimeException;
use Updater\Path\PathValidator;

final readonly class FileOperationStateStore implements OperationStateStore
{
    public function __construct(private string $directory) {}

    public function load(string $operationId): ?OperationState
    {
        $file = $this->file($operationId);
        if (! is_file($file) || is_link($file)) {
            return null;
        }
        try {
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The updater operation state is invalid.', 0, $exception);
        }
        if (! is_array($data)) {
            throw new RuntimeException('The updater operation state is invalid.');
        }

        return OperationState::fromArray($data);
    }

    public function save(OperationState $state): void
    {
        $this->ensureDirectory();
        $file = $this->file($state->id);
        $temporary = $file.'.'.bin2hex(random_bytes(8)).'.tmp';
        try {
            $json = json_encode($state->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (@file_put_contents($temporary, $json, LOCK_EX) === false || ! @rename($temporary, $file)) {
                throw new RuntimeException('The updater operation state cannot be written.');
            }
            @chmod($file, 0600);
        } catch (JsonException $exception) {
            throw new RuntimeException('The updater operation state cannot be encoded.', 0, $exception);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    public function clear(string $operationId): void
    {
        $file = $this->file($operationId);
        if (is_file($file) && ! is_link($file)) {
            @unlink($file);
        }
    }

    private function file(string $operationId): string
    {
        if (preg_match('/^[a-f0-9]{32}$/', $operationId) !== 1) {
            throw new RuntimeException('The updater operation id is invalid.');
        }

        return rtrim($this->directory, '\\/').DIRECTORY_SEPARATOR.$operationId.'.json';
    }

    private function ensureDirectory(): void
    {
        PathValidator::assertNoSymlinkComponents($this->directory);
        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw new RuntimeException('The updater operation state directory cannot be created.');
        }
        if (! is_writable($this->directory)) {
            throw new RuntimeException('The updater operation state directory is not writable.');
        }
    }
}
