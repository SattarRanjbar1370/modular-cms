<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        config(['app.cipher' => 'AES-256-CBC']);
    }

    protected function randomEmail(): string
    {
        return Str::lower(Str::random(12)).'@example.test';
    }
}
