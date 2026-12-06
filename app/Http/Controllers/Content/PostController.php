<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Post;
use App\Models\User;
use App\Services\ContentAuthorizationService;
use App\Services\ContentConflictException;
use App\Services\ContentPresenter;
use App\Services\ContentService;
use App\Services\IdempotencyConflictException;
use App\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function __construct(
        private readonly ContentService $content,
        private readonly ContentAuthorizationService $authorization,
        private readonly ContentPresenter $presenter,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $page = $this->content->listPosts($actor, $request->only(['q', 'status', 'category_id', 'tag_id', 'sort', 'direction', 'per_page', 'trashed']));

        return response()->json(['data' => collect($page->items())->map(fn (Post $post): array => $this->presenter->present($post))->values(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->all();
        $result = $this->idempotency->execute($actor, 'post.create', $request->header('Idempotency-Key'), $input, function () use ($actor, $input): array {
            $post = $this->content->createPost($actor, $input);

            return ['status' => 201, 'body' => ['data' => $this->presenter->present($post)]];
        });

        return response()->json($result['body'], $result['status'])->header('Idempotency-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    public function show(Request $request, Post $post): JsonResponse
    {
        $actor = $this->actor($request);
        if (! $this->authorization->canView($actor, $post)) {
            return response()->json(['message' => 'The post is not available.'], 403);
        }

        return response()->json(['data' => $this->presenter->present($post->load(['categories', 'tags']))]);
    }

    public function update(Request $request, Post $post): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->all();
        try {
            $result = $this->idempotency->execute($actor, 'post.update.'.$post->getKey(), $request->header('Idempotency-Key'), $input, function () use ($actor, $post, $input): array {
                $updated = $this->content->updatePost($actor, $post, $input);

                return ['status' => 200, 'body' => ['data' => $this->presenter->present($updated->load(['categories', 'tags']))]];
            });
        } catch (ContentConflictException) {
            return response()->json(['message' => 'The post changed since it was loaded.'], 409);
        } catch (IdempotencyConflictException) {
            return response()->json(['message' => 'The Idempotency-Key cannot be reused for a different request.'], 409);
        }

        return response()->json($result['body'], $result['status'])->header('Idempotency-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    public function transition(Request $request, Post $post): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->all();
        $status = (string) ($input['status'] ?? '');
        try {
            $result = $this->idempotency->execute($actor, 'post.transition.'.$post->getKey(), $request->header('Idempotency-Key'), $input, function () use ($actor, $post, $status, $input): array {
                $updated = $this->content->transitionPost($actor, $post, $status, $input);

                return ['status' => 200, 'body' => ['data' => $this->presenter->present($updated->load(['categories', 'tags']))]];
            });
        } catch (ContentConflictException) {
            return response()->json(['message' => 'The post changed since it was loaded.'], 409);
        } catch (IdempotencyConflictException) {
            return response()->json(['message' => 'The Idempotency-Key cannot be reused for a different request.'], 409);
        }

        return response()->json($result['body'], $result['status'])->header('Idempotency-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    public function destroy(Request $request, Post $post): JsonResponse
    {
        $this->content->deletePost($this->actor($request), $post);

        return response()->json(['deleted' => true]);
    }

    public function restore(Request $request, Post $post): JsonResponse
    {
        return response()->json(['data' => $this->presenter->present($this->content->restorePost($this->actor($request), $post))]);
    }

    public function forceDestroy(Request $request, Post $post): JsonResponse
    {
        $this->content->forceDeletePost($this->actor($request), $post);

        return response()->json(['deleted_permanently' => true]);
    }

    public function revisions(Request $request, Post $post): JsonResponse
    {
        $revisions = $this->content->revisions($this->actor($request), $post);

        return response()->json(['data' => $revisions->map(fn ($revision): array => ['id' => $revision->getKey(), 'version' => $revision->version, 'change_summary' => $revision->change_summary, 'editor_type' => $revision->editor_type, 'editor_id' => $revision->editor_id, 'created_at' => $revision->created_at])]);
    }

    public function restoreRevision(Request $request, Post $post, int $revision): JsonResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:1']]);
        try {
            $updated = $this->content->restoreRevision($this->actor($request), $post, $revision, (int) $data['lock_version']);
        } catch (ContentConflictException) {
            return response()->json(['message' => 'The post changed since it was loaded.'], 409);
        }

        return response()->json(['data' => $this->presenter->present($updated->load(['categories', 'tags']))]);
    }

    private function actor(Request $request): User|Agent
    {
        $actor = $request->user('api') ?? $request->user('web') ?? $request->user();
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return $actor;
    }
}
