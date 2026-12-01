<?php

declare(strict_types=1);

namespace Installer\Contracts;

use Installer\Diagnostics\DiagnosticResult;

interface DiagnosticCheck
{
    public function run(): DiagnosticResult;
}
