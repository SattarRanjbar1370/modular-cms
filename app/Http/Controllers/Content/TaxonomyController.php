<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Category;
use App\Models\Tag;
use App\Models\User;
use App\Services\TaxonomyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxonomyController extends Controller
{
    public function __construct(private readonly TaxonomyService $taxonomy) {}

    public function categories(Request $request): JsonResponse
    {
        $page = $this->taxonomy->listCategories($this->actor($request), $request->only(['q', 'per_page']));

        return response()->json(['data' => collect($page->items())->map(fn (Category $category): array => [...$category->only(['id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'parent_id', 'posts_count']), 'parent_name' => $category->parent?->name])->values(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $category = $this->taxonomy->createCategory($this->actor($request), $request->all());

        return response()->json(['data' => $category->only(['id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'parent_id'])], 201);
    }

    public function updateCategory(Request $request, Category $category): JsonResponse
    {
        $category = $this->taxonomy->updateCategory($this->actor($request), $category, $request->all());

        return response()->json(['data' => $category->only(['id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'parent_id'])]);
    }

    public function destroyCategory(Request $request, Category $category): JsonResponse
    {
        $this->taxonomy->deleteCategory($this->actor($request), $category);

        return response()->json(['deleted' => true]);
    }

    public function restoreCategory(Request $request, Category $category): JsonResponse
    {
        $category = $this->taxonomy->restoreCategory($this->actor($request), $category);

        return response()->json(['data' => $category->only(['id', 'name', 'slug', 'description', 'parent_id'])]);
    }

    public function tags(Request $request): JsonResponse
    {
        $page = $this->taxonomy->listTags($this->actor($request), $request->only(['q', 'per_page']));

        return response()->json(['data' => collect($page->items())->map(fn (Tag $tag): array => $tag->only(['id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'posts_count']))->values(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function storeTag(Request $request): JsonResponse
    {
        $tag = $this->taxonomy->createTag($this->actor($request), $request->all());

        return response()->json(['data' => $tag->only(['id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url'])], 201);
    }

    public function updateTag(Request $request, Tag $tag): JsonResponse
    {
        $tag = $this->taxonomy->updateTag($this->actor($request), $tag, $request->all());

        return response()->json(['data' => $tag->only(['id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url'])]);
    }

    public function destroyTag(Request $request, Tag $tag): JsonResponse
    {
        $this->taxonomy->deleteTag($this->actor($request), $tag);

        return response()->json(['deleted' => true]);
    }

    public function restoreTag(Request $request, Tag $tag): JsonResponse
    {
        $tag = $this->taxonomy->restoreTag($this->actor($request), $tag);

        return response()->json(['data' => $tag->only(['id', 'name', 'slug', 'description'])]);
    }

    private function actor(Request $request): User|Agent
    {
        $actor = $request->user('api') ?? $request->user('web') ?? $request->user();
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return $actor;
    }
}
