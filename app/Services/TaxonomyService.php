<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaxonomyService
{
    public function __construct(
        private readonly ContentAuthorizationService $authorization,
        private readonly ContentSlugService $slugs,
        private readonly SecurityEventService $events,
    ) {}

    /** @param array<string, mixed> $input */
    public function createCategory(User|Agent $actor, array $input): Category
    {
        return $this->create($actor, Category::class, $input);
    }

    /** @param array<string, mixed> $input */
    public function updateCategory(User|Agent $actor, Category $category, array $input): Category
    {
        return $this->update($actor, $category, $input);
    }

    /** @param array<string, mixed> $input */
    public function createTag(User|Agent $actor, array $input): Tag
    {
        return $this->create($actor, Tag::class, $input);
    }

    /** @param array<string, mixed> $input */
    public function updateTag(User|Agent $actor, Tag $tag, array $input): Tag
    {
        return $this->update($actor, $tag, $input);
    }

    public function listCategories(User|Agent $actor, array $filters = []): LengthAwarePaginator
    {
        $this->assert($this->authorization->can($actor, 'categories', 'view'));

        return Category::query()->with('parent')->withCount('posts')->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', '%'.$q.'%'))->orderBy('name')->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 50))));
    }

    public function listTags(User|Agent $actor, array $filters = []): LengthAwarePaginator
    {
        $this->assert($this->authorization->can($actor, 'tags', 'view'));

        return Tag::query()->withCount('posts')->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', '%'.$q.'%'))->orderBy('name')->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 50))));
    }

    public function deleteCategory(User|Agent $actor, Category $category): void
    {
        $this->assert($this->authorization->can($actor, 'categories', 'delete', $category));
        DB::transaction(function () use ($actor, $category): void {
            if ($category->children()->exists()) {
                throw ValidationException::withMessages(['category' => 'A category with children cannot be deleted.']);
            }
            $category->posts()->detach();
            $category->delete();
            $this->events->audit('category.deleted', $actor, $category);
        });
    }

    public function deleteTag(User|Agent $actor, Tag $tag): void
    {
        $this->assert($this->authorization->can($actor, 'tags', 'delete', $tag));
        DB::transaction(function () use ($actor, $tag): void {
            $tag->posts()->detach();
            $tag->delete();
            $this->events->audit('tag.deleted', $actor, $tag);
        });
    }

    public function restoreCategory(User|Agent $actor, Category $category): Category
    {
        $this->assert($this->authorization->can($actor, 'categories', 'restore', $category));
        $category->restore();
        $this->events->audit('category.restored', $actor, $category);

        return $category->fresh();
    }

    public function restoreTag(User|Agent $actor, Tag $tag): Tag
    {
        $this->assert($this->authorization->can($actor, 'tags', 'restore', $tag));
        $tag->restore();
        $this->events->audit('tag.restored', $actor, $tag);

        return $tag->fresh();
    }

    /** @param class-string<Category|Tag> $model */
    private function create(User|Agent $actor, string $model, array $input): Category|Tag
    {
        $content = new $model;
        $domain = $content instanceof Category ? 'categories' : 'tags';
        $this->assert($this->authorization->can($actor, $domain, 'create'));
        $data = $this->validate($input, true, $content);
        $this->assertSeoIfPresent($actor, $domain, $input);
        $this->slugs->ensureUnique($model, $data['slug']);
        if ($content instanceof Category) {
            $this->validateParent($content, $data['parent_id'] ?? null);
        }
        $content->fill($data);
        $content->save();
        $this->events->audit(($content instanceof Category ? 'category' : 'tag').'.created', $actor, $content);

        return $content->fresh();
    }

    private function update(User|Agent $actor, Category|Tag $content, array $input): Category|Tag
    {
        $domain = $content instanceof Category ? 'categories' : 'tags';
        $this->assert($this->authorization->can($actor, $domain, 'update', $content));
        $data = $this->validate($input, false, $content);
        $this->assertSeoIfPresent($actor, $domain, $input, $content);
        $slug = $data['slug'] ?? $content->slug;
        $this->slugs->ensureUnique($content::class, $slug, (int) $content->getKey());
        if ($content instanceof Category && array_key_exists('parent_id', $data)) {
            $this->validateParent($content, $data['parent_id']);
        }
        if ($data !== []) {
            $content->fill($data);
            $content->lock_version++;
            $content->save();
        }
        $this->events->audit(($content instanceof Category ? 'category' : 'tag').'.updated', $actor, $content);

        return $content->fresh();
    }

    /** @return array<string, mixed> */
    private function validate(array $input, bool $create, Category|Tag $content): array
    {
        $rules = [
            'name' => [$create ? 'required' : 'sometimes', 'string', 'max:150'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:190'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:320'],
            'canonical_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'meta_robots' => ['sometimes', 'nullable', Rule::in(['index,follow', 'index,nofollow', 'noindex,follow', 'noindex,nofollow'])],
            'og_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'og_description' => ['sometimes', 'nullable', 'string', 'max:320'],
            'og_image_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'parent_id' => $content instanceof Category ? ['sometimes', 'nullable', 'integer'] : ['prohibited'],
        ];
        $data = Validator::make($input, $rules)->validate();
        if (array_key_exists('slug', $data)) {
            $data['slug'] = $data['slug'] === null ? $this->slugs->normalize($data['name'] ?? $content->name) : $this->slugs->normalize($data['slug']);
        } elseif ($create) {
            $data['slug'] = $this->slugs->normalize($data['name']);
        }
        if ($content instanceof Category && array_key_exists('parent_id', $data)) {
            $data['parent_id'] = $data['parent_id'] === null ? null : (int) $data['parent_id'];
        }

        return $data;
    }

    private function validateParent(Category $category, ?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }
        if ($parentId === (int) $category->getKey()) {
            throw ValidationException::withMessages(['parent_id' => 'A category cannot be its own parent.']);
        }
        $current = Category::query()->find($parentId);
        $visited = [];
        while ($current) {
            if (isset($visited[$current->getKey()]) || (int) $current->getKey() === (int) $category->getKey()) {
                throw ValidationException::withMessages(['parent_id' => 'The category hierarchy cannot contain a cycle.']);
            }
            $visited[$current->getKey()] = true;
            $current = $current->parent_id ? Category::query()->find($current->parent_id) : null;
        }
    }

    private function assert(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('The actor is not authorized for this taxonomy operation.');
        }
    }

    private function assertSeoIfPresent(User|Agent $actor, string $domain, array $input, Category|Tag|null $content = null): void
    {
        foreach (['meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url'] as $key) {
            if (array_key_exists($key, $input) && ! $this->authorization->can($actor, $domain, 'seo-update', $content)) {
                $this->assert(false);
            }
        }
    }
}
