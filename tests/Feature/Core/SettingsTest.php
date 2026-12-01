<?php

namespace Tests\Feature\Core;

use App\Events\SettingChanged;
use App\Models\Agent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\ApiTokenService;
use App\Services\OwnershipService;
use App\Services\SettingsService;
use Database\Seeders\CoreSettingsSeeder;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
        $this->seed(CoreSettingsSeeder::class);
    }

    public function test_owner_can_read_and_update_public_settings(): void
    {
        $owner = $this->owner();
        $token = $this->token($owner, ['settings.view', 'settings.update']);

        $this->requestWithToken($token)->getJson('/api/v1/settings/site.title')
            ->assertOk()
            ->assertJsonPath('setting.value', 'Modular CMS');

        $this->requestWithToken($token)->putJson('/api/v1/settings/site.title', ['value' => 'Example Site'])
            ->assertOk()
            ->assertJsonPath('setting.value', 'Example Site');

        $this->assertSame('Example Site', app(SettingsService::class)->getPublic('site.title'));
    }

    public function test_agents_can_read_public_settings_but_private_settings_stay_hidden(): void
    {
        $owner = $this->owner();
        $agent = Agent::factory()->create(['responsible_user_id' => $owner->getKey()]);
        $agent->roles()->attach(Role::query()->where('slug', 'agent-site-manager')->firstOrFail(), ['effect' => 'allow']);
        $token = app(ApiTokenService::class)->issue($agent, 'settings-reader', ['settings.view'], null, null, $owner)['plain_text_token'];

        $this->requestWithToken($token)->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonMissing(['key' => 'core.operator_note']);
        $this->requestWithToken($token)->getJson('/api/v1/settings/core.operator_note')->assertForbidden();
        $this->requestWithToken($token)->putJson('/api/v1/settings/site.title', ['value' => 'Not Allowed'])->assertForbidden();
    }

    public function test_agent_with_explicit_update_permission_can_update_and_audit_public_settings(): void
    {
        $owner = $this->owner();
        $agent = Agent::factory()->create(['responsible_user_id' => $owner->getKey()]);
        $access = app(AccessManagementService::class);
        $access->setDirectPermission($owner, $agent, Permission::where('slug', 'settings.view')->firstOrFail());
        $access->setDirectPermission($owner, $agent, Permission::where('slug', 'settings.update')->firstOrFail());
        $token = $this->token($agent, ['settings.view', 'settings.update'], $owner);

        $this->requestWithToken($token)->putJson('/api/v1/settings/site.active', ['value' => false])
            ->assertOk()
            ->assertJsonPath('setting.value', false);
        $this->assertDatabaseHas('setting_changes', ['key' => 'site.active', 'actor_type' => 'agent', 'action' => 'updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'setting.updated', 'target_id' => (string) Setting::where('key', 'site.active')->value('id')]);
    }

    public function test_private_and_sensitive_values_are_owner_only_and_never_returned_raw(): void
    {
        $owner = $this->owner();
        Setting::create([
            'namespace' => 'core',
            'key' => 'core.private_secret',
            'type' => 'string',
            'value' => Crypt::encryptString('do-not-expose'),
            'default_value' => null,
            'validation_rules' => ['required', 'string'],
            'description' => 'Test secret',
            'is_public' => false,
            'is_sensitive' => true,
            'is_protected' => false,
        ]);
        $token = $this->token($owner, ['settings.view', 'settings.update']);

        $this->requestWithToken($token)->getJson('/api/v1/settings/core.private_secret')
            ->assertOk()
            ->assertJsonPath('setting.value', null)
            ->assertJsonPath('setting.is_sensitive', true);
        $this->requestWithToken($token)->putJson('/api/v1/settings/core.private_secret', ['value' => 'updated-secret'])
            ->assertOk()
            ->assertJsonPath('setting.value', null);

        $stored = (string) Setting::where('key', 'core.private_secret')->value('value');
        $this->assertStringNotContainsString('updated-secret', $stored);
        $this->assertDatabaseHas('audit_logs', ['action' => 'setting.updated']);
    }

    public function test_invalid_values_and_app_key_changes_are_rejected(): void
    {
        $owner = $this->owner();
        $service = app(SettingsService::class);

        try {
            $service->update($owner, 'site.active', 'not-a-boolean');
            $this->fail('An invalid typed setting was accepted.');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }

        try {
            $service->update($owner, 'APP_KEY', 'base64:should-not-be-stored');
            $this->fail('APP_KEY was accepted as a site setting.');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }

    public function test_public_value_cache_is_invalidated_after_update_and_event_is_dispatched(): void
    {
        $owner = $this->owner();
        $service = app(SettingsService::class);
        $this->assertSame('Modular CMS', $service->getPublic('site.title'));
        Event::fake([SettingChanged::class]);

        $service->update($owner, 'site.title', 'Cached Update');

        $this->assertSame('Cached Update', $service->getPublic('site.title'));
        Event::assertDispatched(SettingChanged::class, fn (SettingChanged $event): bool => $event->setting->key === 'site.title');
    }

    private function owner(): User
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        return $owner;
    }

    private function token(User|Agent $subject, array $abilities, ?User $issuer = null): string
    {
        return app(ApiTokenService::class)->issue($subject, 'settings-test', $abilities, null, null, $issuer)['plain_text_token'];
    }

    private function requestWithToken(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
