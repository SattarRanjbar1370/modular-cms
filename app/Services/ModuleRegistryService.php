<?php

namespace App\Services;

use App\Contracts\Core\ModuleRegistry;
use App\Models\Module;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class ModuleRegistryService implements ModuleRegistry
{
    /** @return list<Module> */
    public function all(bool $enabledOnly = false): array
    {
        $query = Module::query()->orderBy('slug');
        if ($enabledOnly) {
            $query->where('status', 'enabled');
        }

        return $query->get()->all();
    }

    public function find(string $slug): ?Module
    {
        return Module::query()->where('slug', $slug)->first();
    }

    /** @param array<string, mixed> $definition */
    public function register(array $definition): Module
    {
        $data = Validator::make($definition, [
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9._-]*$/'],
            'name' => ['required', 'string', 'max:150'],
            'version' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
            'service_provider' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:enabled,disabled'],
            'config' => ['nullable', 'array'],
            'dependencies' => ['sometimes', 'array'],
            'minimum_core_version' => ['nullable', 'string', 'max:50'],
            'permissions' => ['sometimes', 'array'],
            'settings' => ['sometimes', 'array'],
            'services' => ['sometimes', 'array'],
            'events' => ['sometimes', 'array'],
            'health_status' => ['sometimes', 'in:unknown,healthy,degraded,unhealthy,incompatible'],
            'health_details' => ['sometimes', 'array'],
            'is_core' => ['sometimes', 'boolean'],
            'installed_at' => ['nullable', 'date'],
        ])->validate();

        $data['dependencies'] = array_key_exists('dependencies', $data)
            ? $this->normalizeDependencies($data['dependencies'])
            : null;
        foreach (['permissions', 'services', 'events'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->normalizeStringList($data[$field], $field);
            }
        }
        $this->assertCoreVersionCompatible($data['minimum_core_version'] ?? null);

        return DB::transaction(function () use ($data): Module {
            $module = Module::query()->where('slug', $data['slug'])->lockForUpdate()->first();
            $isNew = ! $module;
            $module ??= new Module(['slug' => $data['slug']]);
            $module->fill([
                'name' => $data['name'],
                'version' => $data['version'],
                'description' => $data['description'] ?? ($module->description ?? null),
                'service_provider' => $data['service_provider'] ?? ($module->service_provider ?? null),
                'config' => array_key_exists('config', $data) ? $data['config'] : ($module->config ?? null),
                'dependencies' => array_key_exists('dependencies', $data) && $data['dependencies'] !== null ? $data['dependencies'] : ($module->dependencies ?? null),
                'minimum_core_version' => array_key_exists('minimum_core_version', $data) ? $data['minimum_core_version'] : ($module->minimum_core_version ?? null),
                'permissions' => array_key_exists('permissions', $data) ? $data['permissions'] : ($module->permissions ?? null),
                'settings' => array_key_exists('settings', $data) ? $data['settings'] : ($module->settings ?? null),
                'services' => array_key_exists('services', $data) ? $data['services'] : ($module->services ?? null),
                'events' => array_key_exists('events', $data) ? $data['events'] : ($module->events ?? null),
                'health_status' => $data['health_status'] ?? ($module->health_status ?? 'unknown'),
                'health_details' => array_key_exists('health_details', $data) ? $data['health_details'] : ($module->health_details ?? null),
                'is_core' => (bool) ($module->is_core || ($data['is_core'] ?? false)),
                'installed_at' => $data['installed_at'] ?? ($module->installed_at ?? now()),
            ]);
            $desiredStatus = $data['status'] ?? ($isNew ? 'enabled' : $module->status);
            if ($module->is_core && $desiredStatus === 'disabled') {
                throw new InvalidArgumentException('Core modules cannot be disabled.');
            }
            $module->status = $desiredStatus;
            if ($desiredStatus === 'enabled') {
                $this->assertActivationAllowed($module);
            }
            $module->save();

            return $module->fresh();
        });
    }

    public function setEnabled(string $slug, bool $enabled): Module
    {
        return DB::transaction(function () use ($slug, $enabled): Module {
            $module = Module::query()->where('slug', $slug)->lockForUpdate()->first();
            if (! $module) {
                throw new InvalidArgumentException('The requested module does not exist.');
            }
            if (! $enabled && $module->is_core) {
                throw new InvalidArgumentException('Core modules cannot be disabled.');
            }
            if ($enabled) {
                $this->assertActivationAllowed($module);
            } else {
                $this->assertNoEnabledDependents($module);
            }
            $module->forceFill(['status' => $enabled ? 'enabled' : 'disabled'])->save();

            return $module->fresh();
        });
    }

    /** @return array{slug: string, status: string, details: array<string, mixed>} */
    public function health(string $slug): array
    {
        $module = $this->find($slug);
        if (! $module) {
            throw new InvalidArgumentException('The requested module does not exist.');
        }
        $details = $module->health_details ?? [];
        if (! $this->coreVersionMatches($module->minimum_core_version)) {
            return ['slug' => $module->slug, 'status' => 'incompatible', 'details' => [...$details, 'reason' => 'minimum_core_version']];
        }
        foreach ($module->dependencies ?? [] as $dependency => $constraint) {
            $required = $this->find((string) $dependency);
            if (! $required || $required->status !== 'enabled' || ! $this->versionMatches((string) $required->version, (string) $constraint)) {
                return ['slug' => $module->slug, 'status' => 'degraded', 'details' => [...$details, 'missing_dependency' => $dependency]];
            }
        }

        return ['slug' => $module->slug, 'status' => $module->status === 'disabled' ? 'disabled' : ($module->health_status ?: 'unknown'), 'details' => $details];
    }

    /** @param array<mixed> $dependencies */
    private function normalizeDependencies(array $dependencies): array
    {
        $normalized = [];
        if (array_is_list($dependencies)) {
            foreach ($dependencies as $dependency) {
                $normalized[$this->normalizeSlug($dependency, 'dependencies')] = '*';
            }

            return $normalized;
        }
        foreach ($dependencies as $dependency => $constraint) {
            $normalized[$this->normalizeSlug($dependency, 'dependencies')] = is_string($constraint) && $constraint !== '' ? $constraint : '*';
        }

        return $normalized;
    }

    /** @param array<mixed> $values */
    private function normalizeStringList(array $values, string $field): array
    {
        return array_values(array_map(function (mixed $value) use ($field): string {
            if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 255) {
                throw new InvalidArgumentException("The {$field} manifest must contain non-empty strings.");
            }

            return trim($value);
        }, $values));
    }

    private function normalizeSlug(mixed $slug, string $field): string
    {
        if (! is_string($slug) || ! preg_match('/^[a-z0-9][a-z0-9._-]*$/', $slug)) {
            throw new InvalidArgumentException("The {$field} manifest contains an invalid module identifier.");
        }

        return $slug;
    }

    private function assertActivationAllowed(Module $module): void
    {
        if (! $this->coreVersionMatches($module->minimum_core_version)) {
            throw new InvalidArgumentException('The module requires a newer CMS core version.');
        }
        foreach ($module->dependencies ?? [] as $dependency => $constraint) {
            $required = $this->find((string) $dependency);
            if (! $required || $required->status !== 'enabled' || ! $this->versionMatches((string) $required->version, (string) $constraint)) {
                throw new InvalidArgumentException("The module dependency {$dependency} is unavailable or incompatible.");
            }
        }
    }

    private function assertNoEnabledDependents(Module $module): void
    {
        foreach (Module::query()->where('status', 'enabled')->whereKeyNot($module->getKey())->get() as $dependent) {
            if (array_key_exists($module->slug, $dependent->dependencies ?? [])) {
                throw new InvalidArgumentException("The module is required by enabled module {$dependent->slug}.");
            }
        }
    }

    private function assertCoreVersionCompatible(?string $minimum): void
    {
        if (! $this->coreVersionMatches($minimum)) {
            throw new InvalidArgumentException('The module requires a newer CMS core version.');
        }
    }

    private function coreVersionMatches(?string $minimum): bool
    {
        return ! $minimum || $this->versionMatches((string) config('cms.version', '0.0.0'), $minimum);
    }

    private function versionMatches(string $version, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }
        foreach (preg_split('/\s*\|\|\s*/', $constraint) ?: [] as $alternative) {
            if (preg_match('/^(>=|<=|>|<|=|\^|~)?\s*([0-9]+(?:\.[0-9]+){0,2}(?:[-+][0-9A-Za-z.-]+)?)$/', trim($alternative), $matches) !== 1) {
                continue;
            }
            $operator = $matches[1] ?? '=';
            $required = $matches[2];
            if ($operator === '^') {
                $major = (int) explode('.', $required)[0];
                if (version_compare($version, $required, '>=') && version_compare($version, ($major + 1).'.0.0', '<')) {
                    return true;
                }
            } elseif ($operator === '~') {
                $parts = array_map('intval', explode('.', $required));
                $upper = ($parts[0]).'.'.(($parts[1] ?? 0) + 1).'.0';
                if (version_compare($version, $required, '>=') && version_compare($version, $upper, '<')) {
                    return true;
                }
            } elseif (version_compare($version, $required, $operator === '=' ? '==' : $operator)) {
                return true;
            }
        }

        return false;
    }
}
