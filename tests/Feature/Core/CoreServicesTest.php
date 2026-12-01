<?php

namespace Tests\Feature\Core;

use App\Contracts\Core\HealthStatus;
use App\Contracts\Core\ModuleRegistry;
use App\Contracts\Core\SiteConfiguration;
use App\Contracts\Core\VersionInfo;
use Database\Seeders\CoreSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoreServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSettingsSeeder::class);
    }

    public function test_core_contracts_are_bound_and_site_configuration_is_public_only(): void
    {
        $this->assertSame('Modular CMS', app(SiteConfiguration::class)->get('site.title'));
        $this->assertArrayHasKey('site.title', app(SiteConfiguration::class)->all());
        $this->assertSame('0.2.0-dev', app(VersionInfo::class)->version());
        $this->assertSame('ok', app(HealthStatus::class)->check()['status']);
    }

    public function test_module_registry_is_idempotent_and_supports_enablement(): void
    {
        $registry = app(ModuleRegistry::class);
        $first = $registry->register(['slug' => 'sample-module', 'name' => 'Sample Module', 'version' => '1.0.0']);
        $second = $registry->register(['slug' => 'sample-module', 'name' => 'Sample Module', 'version' => '1.1.0']);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame('1.1.0', $second->version);
        $this->assertSame('disabled', $registry->setEnabled('sample-module', false)->status);
        $this->assertCount(0, $registry->all(true));
    }
}
