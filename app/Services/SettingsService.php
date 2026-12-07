<?php

namespace App\Services;

use App\Contracts\Core\AuditLogger;
use App\Contracts\Core\EventDispatcher;
use App\Events\SettingChanged;
use App\Models\Agent;
use App\Models\Setting;
use App\Models\SettingChange;
use App\Models\User;
use App\Support\CoreSettingsCatalog;
use App\Support\SettingKey;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class SettingsService
{
    private const CACHE_TTL_SECONDS = 21600;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SecurityEventService $events,
        private readonly AuditLogger $audit,
        private readonly EventDispatcher $dispatcher,
    ) {}

    public function syncDefinitions(): void
    {
        DB::transaction(function (): void {
            foreach (CoreSettingsCatalog::definitions() as $definition) {
                $namespace = SettingKey::normalizeNamespace((string) $definition['namespace']);
                $key = SettingKey::normalize((string) $definition['key']);
                SettingKey::assertNamespace($key, $namespace);
                $setting = Setting::query()->firstOrNew([
                    'namespace' => $namespace,
                    'key' => $key,
                ]);
                $isNew = ! $setting->exists;
                $setting->fill([
                    'type' => $definition['type'],
                    'default_value' => $this->encodeValue($definition['default'], (bool) $definition['is_sensitive'], (string) $definition['type']),
                    'validation_rules' => $definition['rules'],
                    'description' => $definition['description'],
                    'is_public' => $definition['is_public'],
                    'is_sensitive' => $definition['is_sensitive'],
                    'is_protected' => $definition['is_protected'],
                ]);
                if ($isNew) {
                    $setting->value = $this->encodeValue($definition['default'], (bool) $definition['is_sensitive'], (string) $definition['type']);
                }
                $setting->save();
            }
        });
    }

    /** Internal service access for module settings; never expose this directly through HTTP. */
    public function get(string $key, mixed $default = null): mixed
    {
        $setting = $this->find(SettingKey::normalize($key));

        return $setting ? Cache::remember($this->cacheKey($key), self::CACHE_TTL_SECONDS, fn (): mixed => $this->decodedValue($setting, $default)) : $default;
    }

    public function getPublic(string $key, mixed $default = null): mixed
    {
        $key = SettingKey::normalize($key);
        $setting = $this->find($key);
        if (! $setting || ! $setting->is_public || $setting->is_sensitive) {
            return $default;
        }

        return Cache::remember($this->cacheKey($key), self::CACHE_TTL_SECONDS, fn (): mixed => $this->decodedValue($setting, $default));
    }

    /** @return array<string, mixed> */
    public function publicValues(?string $namespace = null): array
    {
        $namespace = $namespace === null ? null : SettingKey::normalizeNamespace($namespace);
        $query = Setting::query()->where('is_public', true)->where('is_sensitive', false)->orderBy('key');
        if ($namespace !== null) {
            $query->where('namespace', $namespace);
        }

        return $query->get()->mapWithKeys(fn (Setting $setting): array => [$setting->key => $this->decodedValue($setting)])->all();
    }

    /** @return list<array<string, mixed>> */
    public function listForActor(User|Agent $actor, ?string $namespace = null): array
    {
        $this->assertPermission($actor, 'settings.view');
        $namespace = $namespace === null ? null : SettingKey::normalizeNamespace($namespace);
        $canViewPrivate = $this->authorization->isOwner($actor);
        $query = Setting::query()->orderBy('key');
        if ($namespace !== null) {
            $query->where('namespace', $namespace);
        }
        if (! $canViewPrivate) {
            $query->where('is_public', true);
        }

        return $query->get()->map(fn (Setting $setting): array => $this->present($setting))->all();
    }

    /** @return array<string, mixed> */
    public function getForActor(User|Agent $actor, string $key): array
    {
        $this->assertPermission($actor, 'settings.view');
        $setting = $this->findOrFail($key);
        if (! $setting->is_public && ! $this->authorization->isOwner($actor)) {
            throw new AuthorizationException('Private settings are not available to this actor.');
        }

        return $this->present($setting);
    }

    public function update(User|Agent $actor, string $key, mixed $value): Setting
    {
        $this->assertPermission($actor, 'settings.update');
        if ($this->isInfrastructureSecret($key)) {
            throw new InvalidArgumentException('Infrastructure secrets cannot be managed as site settings.');
        }

        $setting = $this->findOrFail($key);
        if ($setting->is_protected) {
            throw new InvalidArgumentException('This setting is protected.');
        }
        if (! $setting->is_public && ! $this->authorization->isOwner($actor)) {
            throw new AuthorizationException('Private settings require the installation owner.');
        }

        $normalized = $this->validateAndNormalize($setting, $value);
        $oldValue = $this->decodedValue($setting);
        $oldHash = $setting->is_sensitive ? null : $this->hashValue($oldValue);
        $newHash = $setting->is_sensitive ? null : $this->hashValue($normalized);

        DB::transaction(function () use ($actor, $setting, $normalized, $oldHash, $newHash, $oldValue): void {
            $setting->value = $this->encodeValue($normalized, $setting->is_sensitive, $setting->type);
            $setting->save();
            SettingChange::query()->create([
                'setting_id' => $setting->getKey(),
                'namespace' => $setting->namespace,
                'key' => $setting->key,
                'actor_type' => $actor instanceof User ? 'human' : 'agent',
                'actor_id' => $actor->getAuthIdentifier(),
                'action' => 'updated',
                'old_value_hash' => $oldHash,
                'new_value_hash' => $newHash,
                'old_value_present' => $oldValue !== null,
                'new_value_present' => $normalized !== null,
                'metadata' => ['type' => $setting->type, 'is_sensitive' => $setting->is_sensitive],
            ]);
            $this->events->record('setting.updated', $actor, true, [
                'setting_key' => $setting->key,
                'namespace' => $setting->namespace,
                'old_value_hash' => $oldHash,
                'new_value_hash' => $newHash,
                'value_changed' => true,
                'is_sensitive' => $setting->is_sensitive,
            ], $setting);
            $this->audit->record('setting.updated', $actor, $setting, [
                'setting_key' => $setting->key,
                'namespace' => $setting->namespace,
                'old_value_hash' => $oldHash,
                'new_value_hash' => $newHash,
                'value_changed' => true,
                'is_sensitive' => $setting->is_sensitive,
            ]);
        });

        $this->forgetCache($setting);
        $this->dispatcher->dispatch(new SettingChanged(
            $setting->fresh(),
            $oldHash,
            $newHash,
            $actor instanceof User ? 'human' : 'agent',
            (int) $actor->getAuthIdentifier(),
        ));

        return $setting->fresh();
    }

    /** @return array<string, mixed> */
    private function present(Setting $setting): array
    {
        return [
            'key' => $setting->key,
            'namespace' => $setting->namespace,
            'type' => $setting->type,
            'value' => $setting->is_sensitive ? null : $this->decodedValue($setting),
            'is_configured' => $setting->value !== null,
            'is_public' => $setting->is_public,
            'is_sensitive' => $setting->is_sensitive,
            'description' => $setting->description,
        ];
    }

    private function find(string $key): ?Setting
    {
        $parts = SettingKey::parts($key);

        return Setting::query()
            ->where('namespace', $parts['namespace'])
            ->where('key', $parts['key'])
            ->first();
    }

    private function findOrFail(string $key): Setting
    {
        return $this->find($key) ?? throw new InvalidArgumentException('The requested setting does not exist.');
    }

    private function assertPermission(User|Agent $actor, string $permission): void
    {
        if (! $this->authorization->allows($actor, $permission)) {
            throw new AuthorizationException('The actor lacks the required settings permission.');
        }
    }

    private function validateAndNormalize(Setting $setting, mixed $value): mixed
    {
        $rules = $setting->validation_rules ?: $this->defaultRules($setting->type);
        if (Validator::make(['value' => $value], ['value' => $rules])->fails()) {
            throw new InvalidArgumentException('The setting value is invalid.');
        }

        return match ($setting->type) {
            'integer' => (int) $value,
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'json' => $value,
            default => $value === null ? null : (string) $value,
        };
    }

    /** @return list<string> */
    private function defaultRules(string $type): array
    {
        return match ($type) {
            'integer' => ['required', 'integer'],
            'boolean' => ['required', 'boolean'],
            'json' => ['required', 'array'],
            default => ['nullable', 'string'],
        };
    }

    private function decodedValue(Setting $setting, mixed $fallback = null): mixed
    {
        $encoded = $setting->value ?? $setting->default_value;
        if ($encoded === null) {
            return $fallback;
        }
        if ($setting->is_sensitive) {
            try {
                $encoded = Crypt::decryptString($encoded);
            } catch (DecryptException) {
                return $fallback;
            }
        }

        return match ($setting->type) {
            'integer' => (int) $encoded,
            'boolean' => filter_var($encoded, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($encoded, true, 512, JSON_THROW_ON_ERROR),
            default => $encoded,
        };
    }

    private function encodeValue(mixed $value, bool $sensitive, string $type): ?string
    {
        if ($value === null) {
            return null;
        }
        $encoded = in_array($type, ['integer', 'boolean', 'json'], true)
            ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            : (string) $value;

        return $sensitive ? Crypt::encryptString($encoded) : $encoded;
    }

    private function hashValue(mixed $value): ?string
    {
        return $value === null
            ? null
            : hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function isInfrastructureSecret(string $key): bool
    {
        $normalized = strtolower(str_replace(['-', '_'], '.', trim($key)));

        return in_array($normalized, ['app.key', 'app.key.value', 'core.app.key', 'system.app.key'], true)
            || strtoupper(trim($key)) === 'APP_KEY';
    }

    private function cacheKey(string $key): string
    {
        return 'cms.settings.value.'.sha1(SettingKey::normalize($key));
    }

    private function forgetCache(Setting $setting): void
    {
        Cache::forget($this->cacheKey($setting->key));
    }
}
