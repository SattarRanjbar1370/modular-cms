<?php

$version = require __DIR__.'/version.php';

return [
    'name' => env('CMS_NAME', $version['product_name']),
    'version' => $version['core'],
];
