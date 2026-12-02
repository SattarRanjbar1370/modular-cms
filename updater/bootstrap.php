<?php

declare(strict_types=1);
use Updater\Version\VersionCatalog;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Updater\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = __DIR__.'/src/'.$relative.'.php';
    if (is_file($file)) {
        require_once $file;
    }
});

return VersionCatalog::fromProjectRoot(dirname(__DIR__));
