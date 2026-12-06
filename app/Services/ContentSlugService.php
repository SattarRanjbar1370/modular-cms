<?php

namespace App\Services;

use App\Models\ContentSlugRedirect;
use App\Models\Page;
use App\Models\Post;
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
        $type = $modelClass === Post::class ? 'post' : ($modelClass === Page::class ? 'page' : null);
        $reserved = $type !== null && ContentSlugRedirect::query()
            ->where('content_type', $type)
            ->where('old_slug', $slug)
            ->when($ignoreId !== null, fn ($redirects) => $redirects->where('content_id', '!=', $ignoreId))
            ->exists();
        if ($query->exists() || $reserved) {
            throw ValidationException::withMessages(['slug' => 'The slug is already in use.']);
        }
    }
}
