<?php

namespace App\Services;

use App\Contracts\Core\SiteConfiguration;

class SiteConfigurationService implements SiteConfiguration
{
    public function __construct(private readonly SettingsService $settings) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->settings->getPublic($key, $default);
    }

    public function all(): array
    {
        return $this->settings->publicValues();
    }
}
