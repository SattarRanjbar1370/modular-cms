<?php

$version = require dirname(__DIR__).'/config/version.php';

return [
    'name' => $version['product_name'],
    'core_version' => $version['core'],
    'version_catalog' => $version,
    'minimum_php' => '8.3.0',
    'session_ttl' => 900,
    'login_window' => 900,
    'login_attempts' => 5,
];
