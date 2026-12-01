<?php

namespace Tests\Feature\Core;

use App\Models\Module;
use App\Models\Setting;
use App\Support\CoreSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CoreSchemaParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_tables_and_columns_exist(): void
    {
        foreach (CoreSchema::tables() as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table));
            $this->assertTrue(Schema::hasColumns($table, $columns));
        }
    }

    public function test_versioned_sql_contract_contains_the_core_schema_without_touching_0001(): void
    {
        $sql = file_get_contents(base_path('database/versions/0002_core_settings_and_modules.sql'));
        $identitySql = file_get_contents(base_path('database/versions/0001_identity_and_access.sql'));

        $this->assertIsString($sql);
        $this->assertIsString($identitySql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `settings`', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `setting_changes`', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `modules`', $sql);
        $this->assertStringContainsString('is_protected', $sql);
        $this->assertStringNotContainsString('CREATE TABLE IF NOT EXISTS `settings`', $identitySql);
    }

    public function test_module_contract_sql_contains_the_additive_manifest_columns(): void
    {
        $sql = file_get_contents(base_path('database/versions/0005_module_registry_contract.sql'));

        $this->assertIsString($sql);
        foreach (['dependencies', 'minimum_core_version', 'permissions', 'settings', 'services', 'events', 'health_status', 'health_details'] as $column) {
            $this->assertStringContainsString('`'.$column.'`', $sql);
        }
        $this->assertStringNotContainsString('DROP TABLE', strtoupper($sql));
    }

    public function test_re_running_migrations_does_not_remove_existing_core_data(): void
    {
        $setting = Setting::create(['namespace' => 'test', 'key' => 'test.value', 'type' => 'string', 'value' => 'keep', 'default_value' => 'default', 'validation_rules' => ['required', 'string'], 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false]);
        $module = Module::create(['slug' => 'test-module', 'name' => 'Test Module', 'version' => '1.0.0', 'status' => 'enabled', 'is_core' => false]);

        Artisan::call('migrate', ['--force' => true]);

        $this->assertDatabaseHas('settings', ['id' => $setting->getKey(), 'value' => 'keep']);
        $this->assertDatabaseHas('modules', ['id' => $module->getKey(), 'slug' => 'test-module']);
    }
}
