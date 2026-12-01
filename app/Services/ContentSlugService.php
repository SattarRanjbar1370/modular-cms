<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ContentSlugService
{
    public function normalize(string $value): string
    {
        $slug = mb_strtolower(trim($value));
        $slug = preg_replace('/[\s_]+/u', '-', $slug) ?? '';
        $slug = preg_replace('/[^\pL\pN-]+/u', '-', $slug) ?? '';
        $slug = trim(preg_replace('/-+/u', '-', $slug) ?? '', '-');
        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'A valid slug is required.']);
        }

        return $slug;
    }

    /** @param class-string<Model> $modelClass */
    public function ensureUnique(string $modelClass, string $slug, ?int $ignoreId = null): void
    {
        $query = $modelClass::query()->where('slug', $slug);
        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['slug' => 'The slug is already in use.']);
        }
    }
}
