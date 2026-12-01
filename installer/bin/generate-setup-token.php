<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("CLI only\n");
}

$root = dirname(__DIR__, 2);
require $root.'/installer/bootstrap.php';

use Installer\Security\SetupTokenStore;
use Installer\Support\Paths;

$paths = new Paths($root);
$store = new SetupTokenStore($paths);
$token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$store->writeHash(password_hash($token, PASSWORD_DEFAULT));
fwrite(STDOUT, "Setup Token (store it securely and do not commit it):\n{$token}\n");
