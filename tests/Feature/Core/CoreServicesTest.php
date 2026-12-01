<?php

namespace Tests\Feature\Core;

use App\Contracts\Core\HealthStatus;
use App\Contracts\Core\ModuleRegistry;
use App\Contracts\Core\SiteConfiguration;
use App\Contracts\Core\VersionInfo;
use App\Contracts\Modules\CommentManager;
use App\Contracts\Modules\MediaManager;
use App\Contracts\Modules\MessageManager;
use App\Contracts\Modules\ThemeRuntime;
use App\Contracts\Modules\VisitorAnalytics;
use Database\Seeders\CoreSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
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

    public function test_core_modules_cannot_be_disabled_and_dependencies_are_checked_without_deleting_metadata(): void
    {
        $registry = app(ModuleRegistry::class);
        $core = $registry->register([
            'slug' => 'core-foundation',
            'name' => 'Core Foundation',
            'version' => '1.0.0',
            'is_core' => true,
            'permissions' => ['core.read'],
            'settings' => ['core.mode'],
            'services' => ['App\\Services\\CoreService'],
            'events' => ['core.ready'],
            'health_status' => 'healthy',
        ]);
        $extension = $registry->register([
            'slug' => 'optional-extension',
            'name' => 'Optional Extension',
            'version' => '1.0.0',
            'status' => 'disabled',
            'dependencies' => ['core-foundation' => '>=1.0.0'],
        ]);

        $this->assertSame('healthy', $registry->health('core-foundation')['status']);
        $this->assertSame(['core-foundation' => '>=1.0.0'], $extension->dependencies);
        $this->assertSame(['core.read'], $core->permissions);

        $registry->setEnabled('optional-extension', true);
        $this->expectException(InvalidArgumentException::class);
        $registry->setEnabled('core-foundation', false);
    }

    public function test_enabled_dependency_cannot_be_disabled_and_module_data_survives_reregistration(): void
    {
        $registry = app(ModuleRegistry::class);
        $registry->register(['slug' => 'base-module', 'name' => 'Base', 'version' => '1.2.0']);
        $module = $registry->register([
            'slug' => 'dependent-module',
            'name' => 'Dependent',
            'version' => '1.0.0',
            'dependencies' => ['base-module' => '^1.0.0'],
            'config' => ['retained' => true],
        ]);
        $updated = $registry->register(['slug' => 'dependent-module', 'name' => 'Dependent v2', 'version' => '1.1.0']);

        $this->assertSame('enabled', $module->status);
        $this->assertSame('Dependent v2', $updated->name);
        $this->assertSame(['retained' => true], $updated->config);
        try {
            $registry->setEnabled('base-module', false);
            $this->fail('An enabled dependency was disabled.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
        $this->assertDatabaseHas('modules', ['slug' => 'dependent-module']);
    }

    public function test_future_module_contracts_are_declared_without_loading_runtime_implementations(): void
    {
        foreach ([
            MediaManager::class,
            CommentManager::class,
            MessageManager::class,
            ThemeRuntime::class,
            VisitorAnalytics::class,
        ] as $contract) {
            $this->assertTrue(interface_exists($contract));
        }
    }
}
