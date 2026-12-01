<?php

declare(strict_types=1);

$application = require dirname(__DIR__, 2).'/installer/bootstrap.php';
$application->handle();
