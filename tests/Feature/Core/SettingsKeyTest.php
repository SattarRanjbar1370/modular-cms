<?php

namespace Tests\Feature\Core;

use App\Models\AuditLog;
use App\Models\SecurityEvent;
use App\Models\Setting;
use App\Models\User;
use App\Services\OwnershipService;
use App\Services\SettingsService;
use App\Support\SettingKey;
use Database\Seeders\CoreSettingsSeeder;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class SettingsKeyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
        $this->seed(CoreSettingsSeeder::class);
    }

    public function test_full_setting_keys_are_namespace_scoped_and_leaf_names_do_not_collide(): void
    {
        Setting::create(['namespace' => 'site', 'key' => 'site.shared', 'type' => 'string', 'value' => 'site-value', 'default_value' => null, 'validation_rules' => ['required', 'string'], 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false]);
        Setting::create(['namespace' => 'module:demo', 'key' => 'module:demo.shared', 'type' => 'string', 'value' => 'module-value', 'default_value' => null, 'validation_rules' => ['required', 'string'], 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false]);

        $service = app(SettingsService::class);
        $this->assertSame('site-value', $service->getPublic('site.shared'));
        $this->assertSame('module-value', $service->getPublic('module:demo.shared'));
        $this->assertSame('module:demo.shared', SettingKey::normalize('MODULE:DEMO.shared'));

        $this->expectException(\InvalidArgumentException::class);
        Setting::create(['namespace' => 'site', 'key' => 'module:demo.shared', 'type' => 'string', 'value' => 'invalid', 'is_public' => true, 'is_sensitive' => false, 'is_protected' => false]);
    }

    public function test_sensitive_setting_changes_record_occurrence_without_value_hashes(): void
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        Setting::create([
            'namespace' => 'core',
            'key' => 'core.sensitive_test',
            'type' => 'string',
            'value' => Crypt::encryptString('before'),
            'default_value' => null,
            'validation_rules' => ['required', 'string'],
            'is_public' => false,
            'is_sensitive' => true,
            'is_protected' => false,
        ]);

        app(SettingsService::class)->update($owner, 'core.sensitive_test', 'after');

        $history = (array) \DB::table('setting_changes')->where('key', 'core.sensitive_test')->first();
        $audit = AuditLog::query()->where('action', 'setting.updated')->latest('id')->firstOrFail();
        $event = SecurityEvent::query()->where('event', 'setting.updated')->latest('created_at')->firstOrFail();
        $this->assertNull($history['old_value_hash']);
        $this->assertNull($history['new_value_hash']);
        $this->assertTrue((bool) $history['new_value_present']);
        $this->assertNull($audit->metadata['old_value_hash'] ?? null);
        $this->assertNull($audit->metadata['new_value_hash'] ?? null);
        $this->assertTrue((bool) ($audit->metadata['value_changed'] ?? false));
        $this->assertNull($event->metadata['old_value_hash'] ?? null);
        $this->assertNull($event->metadata['new_value_hash'] ?? null);
    }
}
