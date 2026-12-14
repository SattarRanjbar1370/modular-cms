<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Models\Agent;
use App\Models\Category;
use App\Models\ContentRevision;
use App\Models\ContentSlugRedirect;
use App\Models\Page;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContentService
{
    public function __construct(
        private readonly ContentAuthorizationService $authorization,
        private readonly ContentSlugService $slugs,
        private readonly ContentSanitizer $sanitizer,
        private readonly SecurityEventService $events,
        private readonly ContentReferenceService $references,
    ) {}

    /** @param array<string, mixed> $input */
    public function createPost(User|Agent $actor, array $input): Post
    {
        return $this->create($actor, Post::class, $input);
    }

    /** @param array<string, mixed> $input */
    public function createPage(User|Agent $actor, array $input): Page
    {
        return $this->create($actor, Page::class, $input);
    }

    /** @param array<string, mixed> $input */
    public function updatePost(User|Agent $actor, Post $post, array $input): Post
    {
        return $this->update($actor, $post, $input);
    }

    /** @param array<string, mixed> $input */
    public function updatePage(User|Agent $actor, Page $page, array $input): Page
    {
        return $this->update($actor, $page, $input);
    }

    /** @param array<string, mixed> $input */
    public function transitionPost(User|Agent $actor, Post $post, string $status, array $input): Post
    {
        return $this->transition($actor, $post, $status, $input);
    }

    /** @param array<string, mixed> $input */
    public function transitionPage(User|Agent $actor, Page $page, string $status, array $input): Page
    {
        return $this->transition($actor, $page, $status, $input);
    }

    /** @param array<string, mixed> $filters */
    public function listPosts(User|Agent $actor, array $filters = []): LengthAwarePaginator
    {
        return $this->list($actor, Post::class, 'posts', $filters);
    }

    /** @param array<string, mixed> $filters */
    public function listPages(User|Agent $actor, array $filters = []): LengthAwarePaginator
    {
        return $this->list($actor, Page::class, 'pages', $filters);
    }

    public function publicPost(string $slug): Post
    {
        return Post::query()
            ->whereIn('status', [ContentStatus::Published, ContentStatus::PendingReview, ContentStatus::Approved, ContentStatus::Scheduled])
            ->whereJsonContains('published_snapshot->slug', $slug)
            ->firstOrFail();
    }

    public function publicPage(string $slug): Page
    {
        return Page::query()
            ->whereIn('status', [ContentStatus::Published, ContentStatus::PendingReview, ContentStatus::Approved, ContentStatus::Scheduled])
            ->whereJsonContains('published_snapshot->slug', $slug)
            ->firstOrFail();
    }

    public function publicPostRedirectTarget(string $slug): ?string
    {
        return $this->publicRedirectTarget('post', Post::class, $slug);
    }

    public function publicPageRedirectTarget(string $slug): ?string
    {
        return $this->publicRedirectTarget('page', Page::class, $slug);
    }

    /** @return Collection<int, ContentRevision> */
    public function revisions(User|Agent $actor, Post|Page $content): Collection
    {
        $this->assert($this->authorization->canViewRevisions($actor, $content));

        return $content->revisions()->latest('version')->get();
    }

    public function restoreRevision(User|Agent $actor, Post|Page $content, int $revisionId, int $expectedLockVersion): Post|Page
    {
        $this->assert($this->authorization->canRestoreRevision($actor, $content));
        $revision = $content->revisions()->whereKey($revisionId)->firstOrFail();
        $model = $content instanceof Post ? Post::class : Page::class;
        $restored = DB::transaction(function () use ($actor, $content, $revision, $expectedLockVersion, $model): Post|Page {
            $locked = $model::query()->lockForUpdate()->findOrFail($content->getKey());
            $this->assertLock($locked, $expectedLockVersion);
            $snapshot = $revision->snapshot ?? [];
            if (isset($snapshot['slug'])) {
                $this->slugs->ensureUnique($model, (string) $snapshot['slug'], (int) $locked->getKey());
            }
            $this->applySnapshot($locked, $snapshot);
            $locked->status = $locked->published_snapshot ? ContentStatus::PendingReview : ContentStatus::Draft;
            $locked->lock_version++;
            $locked->save();
            if ($locked instanceof Post) {
                $this->syncPostTaxonomy($locked, $snapshot['category_ids'] ?? [], $snapshot['tag_ids'] ?? []);
            } elseif (array_key_exists('parent_id', $snapshot)) {
                $this->validatePageParent($locked, $snapshot['parent_id']);
            }
            $this->references->syncSnapshot($locked, $this->snapshot($locked), 'body');
            $newRevision = $this->createRevision($locked, $actor, 'Restored revision '.$revision->version.'.');
            $this->events->audit('content.revision_restored', $actor, $locked, ['revision_id' => $revision->getKey(), 'new_revision_id' => $newRevision->getKey()]);

            return $locked;
        });

        return $restored->fresh();
    }

    public function deletePost(User|Agent $actor, Post $post): void
    {
        $this->delete($actor, $post, false);
    }

    public function deletePage(User|Agent $actor, Page $page): void
    {
        $this->delete($actor, $page, false);
    }

    public function restorePost(User|Agent $actor, Post $post): Post
    {
        return $this->restore($actor, $post);
    }

    public function restorePage(User|Agent $actor, Page $page): Page
    {
        return $this->restore($actor, $page);
    }

    public function forceDeletePost(User|Agent $actor, Post $post): void
    {
        $this->delete($actor, $post, true);
    }

    public function forceDeletePage(User|Agent $actor, Page $page): void
    {
        $this->delete($actor, $page, true);
    }

    public function publishScheduled(int $limit = 100): int
    {
        $published = 0;
        foreach ([Post::class, Page::class] as $model) {
            $ids = $model::query()->where('status', ContentStatus::Scheduled)->where('scheduled_at', '<=', now())->orderBy('scheduled_at')->limit($limit)->pluck('id');
            foreach ($ids as $id) {
                DB::transaction(function () use ($model, $id, &$published): void {
                    $content = $model::query()->lockForUpdate()->find($id);
                    if (! $content || $content->status !== ContentStatus::Scheduled || ! $content->scheduled_at?->isPast()) {
                        return;
                    }
                    $content->status = ContentStatus::Published;
                    $content->published_at = now();
                    $content->scheduled_at = null;
                    $previousSlug = $content->published_snapshot['slug'] ?? null;
                    $content->published_snapshot = $this->snapshot($content);
                    $this->references->syncSnapshot($content, (array) $content->published_snapshot, 'published_body');
                    $this->recordSlugRedirect($content, is_string($previousSlug) ? $previousSlug : null);
                    $content->lock_version++;
                    $content->save();
                    $this->createRevision($content, null, 'Scheduled publication.');
                    $this->events->audit('content.scheduled_published', null, $content, ['status' => ContentStatus::Published->value]);
                    $published++;
                });
            }
        }

        return $published;
    }

    /** @param class-string<Post|Page> $model */
    private function create(User|Agent $actor, string $model, array $input): Post|Page
    {
        $content = new $model;
        $this->assert($this->authorization->canCreate($actor, $content));
        $data = $this->normalize($actor, $content, $input, true);
        $slug = $data['slug'];
        $this->slugs->ensureUnique($model, $slug);
        $domain = $content instanceof Post ? 'posts' : 'pages';
        $this->assertSeoIfPresent($actor, $domain, $input);

        $created = DB::transaction(function () use ($actor, $content, $data): Post|Page {
            $content->fill($data['attributes']);
            $content->forceFill([
                'author_type' => $actor->getMorphClass(),
                'author_id' => $actor->getAuthIdentifier(),
                'status' => ContentStatus::Draft,
                'lock_version' => 1,
            ])->save();
            if ($content instanceof Post) {
                $this->syncPostTaxonomy($content, $data['category_ids'], $data['tag_ids']);
            } else {
                $this->validatePageParent($content, $content->parent_id);
                $this->assertHomepagePermissionIfNeeded($actor, $content);
                if ($content->is_homepage) {
                    Page::query()->whereKeyNot($content->getKey())->update(['is_homepage' => false]);
                }
            }
            $this->references->syncSnapshot($content, $this->snapshot($content), 'body');
            $this->createRevision($content, $actor, $data['change_summary']);
            $this->events->audit(($content instanceof Post ? 'post' : 'page').'.created', $actor, $content);

            return $content;
        });

        return $created->fresh();
    }

    private function update(User|Agent $actor, Post|Page $content, array $input): Post|Page
    {
        $publishedChange = $content->status === ContentStatus::Published || $content->published_snapshot !== null;
        $this->assert($this->authorization->canUpdate($actor, $content, $publishedChange));
        $data = $this->normalize($actor, $content, $input, false);
        $model = $content instanceof Post ? Post::class : Page::class;
        $newSlug = $data['attributes']['slug'] ?? $content->slug;
        $this->slugs->ensureUnique($model, $newSlug, (int) $content->getKey());
        $domain = $content instanceof Post ? 'posts' : 'pages';
        $this->assertSeoIfPresent($actor, $domain, $input, $content);

        $updated = DB::transaction(function () use ($actor, $content, $data, $model, $publishedChange): Post|Page {
            $locked = $model::query()->lockForUpdate()->findOrFail($content->getKey());
            $this->assertLock($locked, $data['expected_lock_version']);
            $this->assert($this->authorization->canUpdate($actor, $locked, $publishedChange));
            $locked->fill($data['attributes']);
            if ($publishedChange && $locked->status === ContentStatus::Published) {
                $locked->status = ContentStatus::PendingReview;
            }
            $locked->lock_version++;
            $locked->save();
            if ($locked instanceof Post && $data['taxonomy_changed']) {
                $this->syncPostTaxonomy($locked, $data['category_ids'], $data['tag_ids']);
            }
            if ($locked instanceof Page) {
                $this->validatePageParent($locked, $locked->parent_id);
                $this->assertHomepagePermissionIfNeeded($actor, $locked);
                if ($locked->is_homepage) {
                    Page::query()->whereKeyNot($locked->getKey())->update(['is_homepage' => false]);
                }
            }
            $this->references->syncSnapshot($locked, $this->snapshot($locked), 'body');
            $this->createRevision($locked, $actor, $data['change_summary']);
            $this->events->audit(($locked instanceof Post ? 'post' : 'page').'.updated', $actor, $locked, ['published_snapshot_preserved' => $publishedChange]);

            return $locked;
        });

        return $updated->fresh();
    }

    private function transition(User|Agent $actor, Post|Page $content, string $status, array $input): Post|Page
    {
        $target = ContentStatus::tryFrom($status);
        if (! $target) {
            throw ValidationException::withMessages(['status' => 'The requested content status is invalid.']);
        }
        $this->assert($this->authorization->canTransition($actor, $content, $target));
        $expected = (int) ($input['lock_version'] ?? 0);
        if ($expected < 1) {
            throw ValidationException::withMessages(['lock_version' => 'The current lock_version is required.']);
        }
        $scheduledAt = null;
        if ($target === ContentStatus::Scheduled) {
            try {
                $scheduledAt = Carbon::parse((string) ($input['scheduled_at'] ?? ''));
            } catch (\Throwable) {
                throw ValidationException::withMessages(['scheduled_at' => 'A valid future scheduled_at is required.']);
            }
            if (! $scheduledAt->isFuture()) {
                throw ValidationException::withMessages(['scheduled_at' => 'scheduled_at must be in the future.']);
            }
        }
        $model = $content instanceof Post ? Post::class : Page::class;
        $changed = DB::transaction(function () use ($actor, $content, $target, $expected, $scheduledAt, $model): Post|Page {
            $locked = $model::query()->lockForUpdate()->findOrFail($content->getKey());
            $this->assertLock($locked, $expected);
            $this->assert($this->authorization->canTransition($actor, $locked, $target));
            $oldStatus = $locked->status;
            if ($oldStatus !== $target) {
                $previousSlug = null;
                if ($target === ContentStatus::Published) {
                    $this->assertPublishedSlugAvailable($model, $locked->slug, (int) $locked->getKey());
                    $previousSlug = $locked->published_snapshot['slug'] ?? null;
                }
                $locked->status = $target;
                $locked->scheduled_at = $scheduledAt;
                if ($target === ContentStatus::Published) {
                    $locked->published_at = now();
                    $locked->published_snapshot = $this->snapshot($locked);
                    $this->references->syncSnapshot($locked, (array) $locked->published_snapshot, 'published_body');
                    $locked->scheduled_at = null;
                    $this->recordSlugRedirect($locked, is_string($previousSlug) ? $previousSlug : null);
                }
                if ($target === ContentStatus::Archived) {
                    $locked->scheduled_at = null;
                }
                $locked->lock_version++;
                $locked->save();
                $this->createRevision($locked, $actor, 'Status changed from '.$oldStatus->value.' to '.$target->value.'.');
                $this->events->audit(($locked instanceof Post ? 'post' : 'page').'.status_changed', $actor, $locked, ['from' => $oldStatus->value, 'to' => $target->value]);
            }

            return $locked;
        });

        return $changed->fresh();
    }

    /** @param class-string<Post|Page> $model */
    private function list(User|Agent $actor, string $model, string $domain, array $filters): LengthAwarePaginator
    {
        $publishedIds = $this->authorization->resourceScopeIds($actor, $domain, 'view');
        $draftIds = $this->authorization->resourceScopeIds($actor, $domain, 'view-drafts');
        $this->assert($publishedIds !== [] || $draftIds !== []);
        $query = $model::query()->with($model === Post::class ? ['categories', 'tags'] : ['parent']);
        if (($filters['trashed'] ?? false) === true || ($filters['trashed'] ?? null) === '1') {
            $query->withTrashed()->whereNotNull($model::query()->getModel()->getQualifiedDeletedAtColumn());
        }
        $query->where(function ($builder) use ($publishedIds, $draftIds): void {
            if ($publishedIds === null) {
                $builder->where('status', ContentStatus::Published);
            } elseif ($publishedIds !== []) {
                $builder->where('status', ContentStatus::Published)->whereIn('id', $publishedIds);
            }
            if ($draftIds === null) {
                $builder->orWhere('status', '<>', ContentStatus::Published);
            } elseif ($draftIds !== []) {
                $builder->orWhere(fn ($drafts) => $drafts->where('status', '<>', ContentStatus::Published)->whereIn('id', $draftIds));
            }
        });
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['q'])) {
            $query->where(function ($builder) use ($filters): void {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], (string) $filters['q']).'%';
                $builder->where('title', 'like', $term)->orWhere('body', 'like', $term);
            });
        }
        if ($model === Post::class && ! empty($filters['category_id'])) {
            $query->whereHas('categories', fn ($builder) => $builder->whereKey($filters['category_id']));
        }
        if ($model === Post::class && ! empty($filters['tag_id'])) {
            $query->whereHas('tags', fn ($builder) => $builder->whereKey($filters['tag_id']));
        }
        $sort = in_array($filters['sort'] ?? '', ['created_at', 'updated_at', 'published_at', 'title'], true) ? $filters['sort'] : 'created_at';
        $direction = ($filters['direction'] ?? '') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $direction)->paginate(min(100, max(1, (int) ($filters['per_page'] ?? 20))));
    }

    private function delete(User|Agent $actor, Post|Page $content, bool $permanent): void
    {
        $this->assert($this->authorization->canDelete($actor, $content, $permanent));
        DB::transaction(function () use ($actor, $content, $permanent): void {
            $locked = ($content instanceof Post ? Post::class : Page::class)::query()->lockForUpdate()->findOrFail($content->getKey());
            if ($permanent) {
                $locked->forceDelete();
            } else {
                $locked->delete();
            }
            $this->events->audit(($content instanceof Post ? 'post' : 'page').'.'.($permanent ? 'force_deleted' : 'deleted'), $actor, $locked);
        });
    }

    private function restore(User|Agent $actor, Post|Page $content): Post|Page
    {
        $this->assert($this->authorization->canRestore($actor, $content));
        DB::transaction(function () use ($actor, $content): void {
            $content->restore();
            $this->events->audit(($content instanceof Post ? 'post' : 'page').'.restored', $actor, $content);
        });

        return $content->fresh();
    }

    /** @return array{attributes: array<string, mixed>, category_ids: list<int>, tag_ids: list<int>, taxonomy_changed: bool, change_summary: ?string, expected_lock_version?: int, slug: string} */
    private function normalize(User|Agent $actor, Post|Page $content, array $input, bool $create): array
    {
        $rules = [
            'title' => [$create ? 'required' : 'sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:190'],
            'body' => [$create ? 'required' : 'sometimes', 'string', 'max:'.(int) config('content.max_body_length', 200000)],
            'body_format' => ['sometimes', 'in:html,text'],
            'featured_media_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:320'],
            'canonical_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'meta_robots' => ['sometimes', 'nullable', Rule::in(['index,follow', 'index,nofollow', 'noindex,follow', 'noindex,nofollow'])],
            'og_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'og_description' => ['sometimes', 'nullable', 'string', 'max:320'],
            'og_image_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'change_summary' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'lock_version' => [$create ? 'sometimes' : 'required', 'integer', 'min:1'],
        ];
        if ($content instanceof Post) {
            $rules += [
                'excerpt' => [$create ? 'nullable' : 'sometimes', 'nullable', 'string', 'max:5000'],
                'comments_enabled' => ['sometimes', 'boolean'],
                'is_featured' => ['sometimes', 'boolean'],
                'category_ids' => ['sometimes', 'array', 'max:50'],
                'category_ids.*' => ['integer'],
                'tag_ids' => ['sometimes', 'array', 'max:100'],
                'tag_ids.*' => ['integer'],
            ];
        } else {
            $rules += [
                'is_homepage' => ['sometimes', 'boolean'],
                'show_in_navigation' => ['sometimes', 'boolean'],
                'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
                'parent_id' => ['sometimes', 'nullable', 'integer'],
            ];
        }
        $validated = Validator::make($input, $rules)->validate();
        $bodyFormat = $validated['body_format'] ?? $content->body_format ?? 'html';
        if (array_key_exists('body', $validated) && $bodyFormat === 'html') {
            $validated['body'] = $this->sanitizer->sanitize($validated['body']);
        }
        $slug = array_key_exists('slug', $validated) && $validated['slug'] !== null
            ? $this->slugs->normalize($validated['slug'])
            : ($create ? $this->slugs->normalize($validated['title']) : $content->slug);
        $attributes = array_intersect_key($validated, array_flip(['title', 'slug', 'excerpt', 'body', 'body_format', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'comments_enabled', 'is_featured', 'is_homepage', 'show_in_navigation', 'sort_order', 'parent_id']));
        $attributes['slug'] = $slug;
        if ($create) {
            $attributes += $content instanceof Post ? ['body_format' => 'html', 'comments_enabled' => true, 'is_featured' => false] : ['body_format' => 'html', 'is_homepage' => false, 'show_in_navigation' => true, 'sort_order' => 0, 'parent_id' => null];
        }
        $categoryIds = array_values(array_unique(array_map('intval', $validated['category_ids'] ?? ($content instanceof Post ? $content->categories()->pluck('categories.id')->all() : []))));
        $tagIds = array_values(array_unique(array_map('intval', $validated['tag_ids'] ?? ($content instanceof Post ? $content->tags()->pluck('tags.id')->all() : []))));
        if ($content instanceof Post) {
            $this->assertTaxonomyExists(Category::class, $categoryIds, 'category_ids');
            $this->assertTaxonomyExists(Tag::class, $tagIds, 'tag_ids');
        }

        return [
            'attributes' => $attributes,
            'category_ids' => $categoryIds,
            'tag_ids' => $tagIds,
            'taxonomy_changed' => $content instanceof Post && (array_key_exists('category_ids', $validated) || array_key_exists('tag_ids', $validated)),
            'change_summary' => $validated['change_summary'] ?? null,
            'expected_lock_version' => $create ? null : (int) $validated['lock_version'],
            'slug' => $slug,
        ];
    }

    private function assertSeoIfPresent(User|Agent $actor, string $domain, array $input, Post|Page|null $content = null): void
    {
        foreach (['meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url'] as $key) {
            if (array_key_exists($key, $input) && ! $this->authorization->can($actor, $domain, 'seo-update', $content)) {
                $this->assert(false);
            }
        }
    }

    /** @param class-string<Post|Page> $model */
    private function publicRedirectTarget(string $type, string $model, string $slug): ?string
    {
        $redirect = ContentSlugRedirect::query()->where('content_type', $type)->where('old_slug', $slug)->first();
        if (! $redirect || $redirect->target_slug === $slug) {
            return null;
        }

        $targetIsPublished = $model::query()
            ->whereKey($redirect->content_id)
            ->whereIn('status', [ContentStatus::Published, ContentStatus::PendingReview, ContentStatus::Approved, ContentStatus::Scheduled])
            ->whereJsonContains('published_snapshot->slug', $redirect->target_slug)
            ->exists();

        return $targetIsPublished ? $redirect->target_slug : null;
    }

    private function recordSlugRedirect(Post|Page $content, ?string $previousSlug): void
    {
        $currentSlug = $content->published_snapshot['slug'] ?? null;
        if (! is_string($previousSlug) || ! is_string($currentSlug) || $previousSlug === $currentSlug) {
            return;
        }

        $type = $content instanceof Post ? 'post' : 'page';
        ContentSlugRedirect::query()
            ->where('content_type', $type)
            ->where('content_id', $content->getKey())
            ->update(['target_slug' => $currentSlug]);

        // A slug being reclaimed by this publication must no longer redirect away.
        ContentSlugRedirect::query()
            ->where('content_type', $type)
            ->where('old_slug', $currentSlug)
            ->delete();

        ContentSlugRedirect::query()->updateOrCreate(
            ['content_type' => $type, 'old_slug' => $previousSlug],
            ['content_id' => $content->getKey(), 'target_slug' => $currentSlug],
        );
    }

    private function assertHomepagePermissionIfNeeded(User|Agent $actor, Page $page): void
    {
        if ($page->is_homepage && ! $this->authorization->can($actor, 'pages', 'homepage', $page)) {
            $this->assert(false);
        }
    }

    private function assertTaxonomyExists(string $model, array $ids, string $field): void
    {
        if ($ids !== [] && $model::query()->whereIn('id', $ids)->whereNull('deleted_at')->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => 'One or more taxonomy records are unavailable.']);
        }
    }

    /** @param class-string<Post|Page> $model */
    private function assertPublishedSlugAvailable(string $model, string $slug, int $ignoreId): void
    {
        if ($model::query()
            ->whereKeyNot($ignoreId)
            ->whereIn('status', [ContentStatus::Published, ContentStatus::PendingReview, ContentStatus::Approved, ContentStatus::Scheduled])
            ->whereJsonContains('published_snapshot->slug', $slug)
            ->exists()) {
            throw ValidationException::withMessages(['slug' => 'The slug is already used by published content.']);
        }
    }

    private function syncPostTaxonomy(Post $post, array $categoryIds, array $tagIds): void
    {
        $post->categories()->sync($categoryIds);
        $post->tags()->sync($tagIds);
    }

    private function validatePageParent(Page $page, ?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }
        if ($parentId === (int) $page->getKey()) {
            throw ValidationException::withMessages(['parent_id' => 'A page cannot be its own parent.']);
        }
        $visited = [];
        $current = Page::query()->find($parentId);
        while ($current) {
            if (isset($visited[$current->getKey()])) {
                throw ValidationException::withMessages(['parent_id' => 'The page hierarchy contains a cycle.']);
            }
            $visited[$current->getKey()] = true;
            if ((int) $current->getKey() === (int) $page->getKey()) {
                throw ValidationException::withMessages(['parent_id' => 'The page hierarchy cannot contain a cycle.']);
            }
            $current = $current->parent_id ? Page::query()->find($current->parent_id) : null;
        }
    }

    private function assertLock(Model $content, int $expected): void
    {
        if ((int) $content->lock_version !== $expected) {
            throw new ContentConflictException('The content was changed by another request.');
        }
    }

    private function assert(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('The actor is not authorized for this content operation.');
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(Post|Page $content): array
    {
        $snapshot = [
            'modified_at' => now()->toIso8601String(),
            'title' => $content->title,
            'slug' => $content->slug,
            'body' => $content->body,
            'body_format' => $content->body_format,
            'featured_media_reference' => $content->featured_media_reference,
            'meta_title' => $content->meta_title,
            'meta_description' => $content->meta_description,
            'canonical_url' => $content->canonical_url,
            'meta_robots' => $content->meta_robots,
            'og_title' => $content->og_title,
            'og_description' => $content->og_description,
            'og_image_url' => $content->og_image_url,
        ];
        if ($content instanceof Post) {
            return [
                ...$snapshot,
                'excerpt' => $content->excerpt,
                'comments_enabled' => $content->comments_enabled,
                'is_featured' => $content->is_featured,
                'category_ids' => $content->categories()->pluck('categories.id')->all(),
                'tag_ids' => $content->tags()->pluck('tags.id')->all(),
            ];
        }

        return [...$snapshot, 'is_homepage' => $content->is_homepage, 'show_in_navigation' => $content->show_in_navigation, 'sort_order' => $content->sort_order, 'parent_id' => $content->parent_id];
    }

    private function applySnapshot(Post|Page $content, array $snapshot): void
    {
        $content->fill(array_intersect_key($snapshot, array_flip(['title', 'slug', 'excerpt', 'body', 'body_format', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'comments_enabled', 'is_featured', 'is_homepage', 'show_in_navigation', 'sort_order', 'parent_id'])));
    }

    private function createRevision(Post|Page $content, User|Agent|null $actor, ?string $summary): ContentRevision
    {
        $version = ((int) $content->revision_version) + 1;
        $content->forceFill(['revision_version' => $version])->saveQuietly();

        $revision = ContentRevision::query()->create([
            'revisionable_type' => $content->getMorphClass(),
            'revisionable_id' => $content->getKey(),
            'version' => $version,
            'snapshot' => $this->snapshot($content),
            'change_summary' => $summary,
            'editor_type' => $actor ? $actor->getMorphClass() : 'system',
            'editor_id' => $actor?->getAuthIdentifier() ?? 0,
        ]);
        $this->references->syncSnapshot($content, $revision->snapshot, 'revision:'.$version);

        return $revision;
    }
}
