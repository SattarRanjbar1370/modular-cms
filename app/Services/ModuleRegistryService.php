<?php

namespace App\Services;

use App\Contracts\Core\ModuleRegistry;
use App\Models\Module;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class ModuleRegistryService implements ModuleRegistry
{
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
            'is_core' => ['sometimes', 'boolean'],
            'installed_at' => ['nullable', 'date'],
        ])->validate();

        return Module::query()->updateOrCreate(
            ['slug' => $data['slug']],
            [
                'name' => $data['name'],
                'version' => $data['version'],
                'description' => $data['description'] ?? null,
                'service_provider' => $data['service_provider'] ?? null,
                'status' => $data['status'] ?? 'enabled',
                'config' => $data['config'] ?? null,
                'is_core' => $data['is_core'] ?? false,
                'installed_at' => $data['installed_at'] ?? now(),
            ],
        );
    }

    public function setEnabled(string $slug, bool $enabled): Module
    {
        $module = $this->find($slug);
        if (! $module) {
            throw new InvalidArgumentException('The requested module does not exist.');
        }
        $module->forceFill(['status' => $enabled ? 'enabled' : 'disabled'])->save();

        return $module->fresh();
    }
}
