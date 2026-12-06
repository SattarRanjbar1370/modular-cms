<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Services\ContentAuthorizationService;
use App\Services\ContentPresenter;
use App\Services\ContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminContentController extends Controller
{
    public function __construct(
        private readonly ContentService $content,
        private readonly ContentAuthorizationService $authorization,
    ) {}

    public function duplicatePost(Request $request, Post $post): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->authorization->canView($actor, $post), 403);
        $copy = $this->content->createPost($actor, [
            'title' => $post->title.' — نسخه',
            'body' => $post->body,
            'body_format' => $post->body_format,
            'excerpt' => $post->excerpt,
            'category_ids' => $post->categories()->pluck('categories.id')->all(),
            'tag_ids' => $post->tags()->pluck('tags.id')->all(),
        ]);

        return response()->json(['data' => app(ContentPresenter::class)->present($copy)], 201);
    }

    public function duplicatePage(Request $request, Page $page): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->authorization->canView($actor, $page), 403);
        $copy = $this->content->createPage($actor, [
            'title' => $page->title.' — نسخه',
            'body' => $page->body,
            'body_format' => $page->body_format,
            'parent_id' => $page->parent_id,
        ]);

        return response()->json(['data' => app(ContentPresenter::class)->present($copy)], 201);
    }

    public function bulkPosts(Request $request): JsonResponse
    {
        return $this->bulk($request, Post::class);
    }

    public function bulkPages(Request $request): JsonResponse
    {
        return $this->bulk($request, Page::class);
    }

    /** @param class-string<Post|Page> $model */
    private function bulk(Request $request, string $model): JsonResponse
    {
        $input = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'action' => ['required', 'in:trash,restore,delete_permanently,publish,draft'],
        ]);
        $actor = $this->actor($request);
        $affected = DB::transaction(function () use ($model, $input, $actor): int {
            foreach ($input['ids'] as $id) {
                $item = $model::withTrashed()->findOrFail($id);
                if ($model === Post::class) {
                    $this->applyPostAction($actor, $item, $input['action']);
                } else {
                    $this->applyPageAction($actor, $item, $input['action']);
                }
            }

            return count($input['ids']);
        });

        return response()->json(['affected' => $affected]);
    }

    private function actor(Request $request): User|Agent
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return $actor;
    }

    private function applyPostAction(User|Agent $actor, Post $post, string $action): void
    {
        if ($action === 'trash') {
            $this->content->deletePost($actor, $post);
        } elseif ($action === 'restore') {
            $this->content->restorePost($actor, $post);
        } elseif ($action === 'delete_permanently') {
            $this->content->forceDeletePost($actor, $post);
        } elseif ($action === 'publish') {
            $this->content->transitionPost($actor, $post, 'published', ['lock_version' => $post->lock_version]);
        } else {
            $this->content->transitionPost($actor, $post, 'draft', ['lock_version' => $post->lock_version]);
        }
    }

    private function applyPageAction(User|Agent $actor, Page $page, string $action): void
    {
        if ($action === 'trash') {
            $this->content->deletePage($actor, $page);
        } elseif ($action === 'restore') {
            $this->content->restorePage($actor, $page);
        } elseif ($action === 'delete_permanently') {
            $this->content->forceDeletePage($actor, $page);
        } elseif ($action === 'publish') {
            $this->content->transitionPage($actor, $page, 'published', ['lock_version' => $page->lock_version]);
        } else {
            $this->content->transitionPage($actor, $page, 'draft', ['lock_version' => $page->lock_version]);
        }
    }
}
