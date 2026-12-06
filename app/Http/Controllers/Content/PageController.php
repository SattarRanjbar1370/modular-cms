<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Page;
use App\Models\User;
use App\Services\ContentAuthorizationService;
use App\Services\ContentConflictException;
use App\Services\ContentPresenter;
use App\Services\ContentService;
use App\Services\IdempotencyConflictException;
use App\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function __construct(
        private readonly ContentService $content,
        private readonly ContentAuthorizationService $authorization,
        private readonly ContentPresenter $presenter,
        private readonly IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->content->listPages($this->actor($request), $request->only(['q', 'status', 'sort', 'direction', 'per_page', 'trashed']));

        return response()->json(['data' => collect($page->items())->map(fn (Page $item): array => $this->presenter->present($item))->values(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->all();
        $result = $this->idempotency->execute($actor, 'page.create', $request->header('Idempotency-Key'), $input, function () use ($actor, $input): array {
            $page = $this->content->createPage($actor, $input);

            return ['status' => 201, 'body' => ['data' => $this->presenter->present($page)]];
        });

        return response()->json($result['body'], $result['status'])->header('Idempotency-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    public function show(Request $request, Page $page): JsonResponse
    {
        $actor = $this->actor($request);
        if (! $this->authorization->canView($actor, $page)) {
            return response()->json(['message' => 'The page is not available.'], 403);
        }

        return response()->json(['data' => $this->presenter->present($page)]);
    }

    public function update(Request $request, Page $page): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->all();
        try {
            $result = $this->idempotency->execute($actor, 'page.update.'.$page->getKey(), $request->header('Idempotency-Key'), $input, function () use ($actor, $page, $input): array {
                $updated = $this->content->updatePage($actor, $page, $input);

                return ['status' => 200, 'body' => ['data' => $this->presenter->present($updated)]];
            });
        } catch (ContentConflictException) {
            return response()->json(['message' => 'The page changed since it was loaded.'], 409);
        } catch (IdempotencyConflictException) {
            return response()->json(['message' => 'The Idempotency-Key cannot be reused for a different request.'], 409);
        }

        return response()->json($result['body'], $result['status'])->header('Idempotency-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    public function transition(Request $request, Page $page): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->all();
        $status = (string) ($input['status'] ?? '');
        try {
            $result = $this->idempotency->execute($actor, 'page.transition.'.$page->getKey(), $request->header('Idempotency-Key'), $input, function () use ($actor, $page, $status, $input): array {
                $updated = $this->content->transitionPage($actor, $page, $status, $input);

                return ['status' => 200, 'body' => ['data' => $this->presenter->present($updated)]];
            });
        } catch (ContentConflictException) {
            return response()->json(['message' => 'The page changed since it was loaded.'], 409);
        } catch (IdempotencyConflictException) {
            return response()->json(['message' => 'The Idempotency-Key cannot be reused for a different request.'], 409);
        }

        return response()->json($result['body'], $result['status'])->header('Idempotency-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    public function destroy(Request $request, Page $page): JsonResponse
    {
        $this->content->deletePage($this->actor($request), $page);

        return response()->json(['deleted' => true]);
    }

    public function restore(Request $request, Page $page): JsonResponse
    {
        return response()->json(['data' => $this->presenter->present($this->content->restorePage($this->actor($request), $page))]);
    }

    public function forceDestroy(Request $request, Page $page): JsonResponse
    {
        $this->content->forceDeletePage($this->actor($request), $page);

        return response()->json(['deleted_permanently' => true]);
    }

    public function revisions(Request $request, Page $page): JsonResponse
    {
        $revisions = $this->content->revisions($this->actor($request), $page);

        return response()->json(['data' => $revisions->map(fn ($revision): array => ['id' => $revision->getKey(), 'version' => $revision->version, 'change_summary' => $revision->change_summary, 'editor_type' => $revision->editor_type, 'editor_id' => $revision->editor_id, 'created_at' => $revision->created_at])]);
    }

    public function restoreRevision(Request $request, Page $page, int $revision): JsonResponse
    {
        $data = $request->validate(['lock_version' => ['required', 'integer', 'min:1']]);
        try {
            $updated = $this->content->restoreRevision($this->actor($request), $page, $revision, (int) $data['lock_version']);
        } catch (ContentConflictException) {
            return response()->json(['message' => 'The page changed since it was loaded.'], 409);
        }

        return response()->json(['data' => $this->presenter->present($updated)]);
    }

    private function actor(Request $request): User|Agent
    {
        $actor = $request->user('api') ?? $request->user('web') ?? $request->user();
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return $actor;
    }
}
