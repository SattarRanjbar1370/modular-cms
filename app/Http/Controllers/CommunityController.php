<?php

namespace App\Http\Controllers;

use App\Contracts\Core\AuditLogger;
use App\Models\Agent;
use App\Models\Comment;
use App\Models\Message;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\CommentManagerService;
use App\Services\MessageManagerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommunityController extends Controller
{
    public function __construct(
        private readonly CommentManagerService $comments,
        private readonly MessageManagerService $messages,
        private readonly AuthorizationService $authorization,
        private readonly AuditLogger $audit,
    ) {}

    public function storeComment(Request $request): JsonResponse
    {
        try {
            $actor = $request->user('api') ?? $request->user('web');
            $id = $this->comments->create($actor instanceof User || $actor instanceof Agent ? $actor : null, (string) $request->input('content_type'), (string) $request->input('content_id'), $request->all());

            return response()->json(['comment' => ['id' => $id, 'status' => 'pending']], 201);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The comment is not permitted.'], 403);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function replyComment(Request $request, Comment $comment): JsonResponse
    {
        $actor = $this->actor($request);
        try {
            $id = $this->comments->reply($actor, (string) $comment->getKey(), $request->all());

            return response()->json(['comment' => ['id' => $id, 'status' => 'pending']], 201);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The reply is not permitted.'], 403);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function reportComment(Request $request, Comment $comment): JsonResponse
    {
        try {
            $actor = $request->user('api') ?? $request->user('web');
            $id = $this->comments->report($actor instanceof User || $actor instanceof Agent ? $actor : null, (string) $comment->getKey(), (string) $request->input('reason'));

            return response()->json(['report' => ['id' => $id]], 201);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function comments(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $query = Comment::query()->with('parent')->orderByDesc('created_at');
        $this->applyCommentFilters($query, $request, $actor);
        if ($request->boolean('trashed')) {
            $query->onlyTrashed();
        }
        $page = $query->paginate(min(100, max(1, (int) $request->input('per_page', 20))));

        return response()->json(['data' => collect($page->items())->map(fn (Comment $comment): array => $this->commentData($comment))->values(), 'meta' => $this->pageMeta($page)]);
    }

    public function moderateComment(Request $request, Comment $comment): JsonResponse
    {
        try {
            $this->comments->moderate($this->actor($request), (string) $comment->getKey(), (string) $request->input('decision'));

            return response()->json(['message' => 'Comment moderation saved.']);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The moderation is not permitted.'], 403);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function bulkComments(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $ids = array_values(array_filter(array_map('strval', (array) $request->input('ids', []))));
        $action = (string) $request->input('action');
        if (! in_array($action, ['approve', 'reject', 'spam', 'delete', 'restore'], true) || count($ids) > 100) {
            return response()->json(['message' => 'The bulk operation is invalid.'], 422);
        }
        $affected = 0;
        foreach ($ids as $id) {
            $comment = $action === 'restore' ? Comment::withTrashed()->find($id) : Comment::query()->find($id);
            if (! $comment || ! $this->comments->authorize($actor, $id, $action === 'delete' ? 'delete' : ($action === 'restore' ? 'restore' : 'moderate'))) {
                continue;
            }
            if ($action === 'delete') {
                $comment->delete();
                $this->audit->record('comment.deleted', $actor, $comment);
            } elseif ($action === 'restore') {
                $comment->restore();
                $this->audit->record('comment.restored', $actor, $comment);
            } else {
                $this->comments->moderate($actor, $id, $action === 'approve' ? 'approved' : ($action === 'reject' ? 'rejected' : 'spam'));
            }
            $affected++;
        }

        return response()->json(['affected' => $affected]);
    }

    public function destroyComment(Request $request, Comment $comment): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->comments->authorize($actor, (string) $comment->getKey(), 'delete'), 403);
        $comment->delete();
        $this->audit->record('comment.deleted', $actor, $comment);

        return response()->json(['message' => 'Comment moved to trash.']);
    }

    public function restoreComment(Request $request, Comment $comment): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->comments->authorize($actor, (string) $comment->getKey(), 'restore'), 403);
        $comment->restore();
        $this->audit->record('comment.restored', $actor, $comment);

        return response()->json(['message' => 'Comment restored.']);
    }

    public function storeMessage(Request $request): JsonResponse
    {
        try {
            $actor = $request->user('api') ?? $request->user('web');
            $id = $this->messages->receive($actor instanceof User || $actor instanceof Agent ? $actor : null, $request->all());

            return response()->json(['message' => ['id' => $id, 'status' => 'unread']], 201);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The message is not permitted.'], 403);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function messages(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $query = Message::query()->with(['replies' => fn ($q) => $q->latest()])->orderByDesc('created_at');
        if ($request->filled('status') && in_array($request->input('status'), ['unread', 'read', 'replied', 'archived'], true)) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $query->where(function (Builder $builder) use ($q): void {
                $builder->where('sender_name', 'like', '%'.$q.'%')->orWhere('sender_email', 'like', '%'.$q.'%')->orWhere('subject', 'like', '%'.$q.'%');
            });
        }
        $scope = $this->authorization->resourceScopeIds($actor, 'messages.view', 'message');
        if ($scope === []) {
            $query->whereRaw('1 = 0');
        } elseif ($scope !== null) {
            $query->whereIn('id', $scope);
        }
        $page = $query->paginate(min(100, max(1, (int) $request->input('per_page', 20))));

        return response()->json(['data' => collect($page->items())->map(fn (Message $message): array => $this->messageData($message))->values(), 'meta' => $this->pageMeta($page)]);
    }

    public function markMessageRead(Request $request, Message $message): JsonResponse
    {
        try {
            $this->messages->markRead($this->actor($request), (string) $message->getKey());

            return response()->json(['message' => 'Message marked as read.']);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The operation is not permitted.'], 403);
        }
    }

    public function archiveMessage(Request $request, Message $message): JsonResponse
    {
        try {
            $this->messages->archive($this->actor($request), (string) $message->getKey());

            return response()->json(['message' => 'Message archived.']);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The operation is not permitted.'], 403);
        }
    }

    public function replyMessage(Request $request, Message $message): JsonResponse
    {
        try {
            $id = $this->messages->reply($this->actor($request), (string) $message->getKey(), (string) $request->input('body'));

            return response()->json(['reply' => ['id' => $id, 'delivery_status' => 'internal']]);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The operation is not permitted.'], 403);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function assignMessage(Request $request, Message $message): JsonResponse
    {
        $actor = $this->actor($request);
        $type = (string) $request->input('assignee_type');
        $id = (int) $request->input('assignee_id');
        $assignee = $type === 'agent' ? Agent::query()->findOrFail($id) : User::query()->findOrFail($id);
        try {
            $this->messages->assign($actor, (string) $message->getKey(), $assignee);

            return response()->json(['message' => 'Message assigned.']);
        } catch (AuthorizationException $exception) {
            return response()->json(['message' => 'The operation is not permitted.'], 403);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function health(): JsonResponse
    {
        return response()->json(['health' => app('App\\Contracts\\Core\\HealthStatus')->check()]);
    }

    private function actor(Request $request): User|Agent
    {
        $actor = $request->user('api') ?? $request->user('web');
        abort_unless($actor instanceof User || $actor instanceof Agent, 401);

        return $actor;
    }

    private function applyCommentFilters(Builder $query, Request $request, User|Agent $actor): void
    {
        if ($request->filled('status') && in_array($request->input('status'), ['pending', 'approved', 'rejected', 'spam'], true)) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('content_type')) {
            $query->where('content_type', in_array($request->input('content_type'), ['post', 'page'], true) ? $request->input('content_type') : '');
        }
        if ($request->filled('q')) {
            $term = trim((string) $request->input('q'));
            $query->where(function (Builder $builder) use ($term): void {
                $builder->where('body', 'like', '%'.$term.'%')->orWhere('guest_name', 'like', '%'.$term.'%')->orWhere('guest_email', 'like', '%'.$term.'%');
            });
        }
        $scope = $this->authorization->resourceScopeIds($actor, 'comments.view', 'comment');
        if ($scope === []) {
            $query->whereRaw('1 = 0');
        } elseif ($scope !== null) {
            $query->whereIn('id', $scope);
        }
    }

    /** @return array<string, mixed> */
    private function commentData(Comment $comment): array
    {
        return ['id' => $comment->getKey(), 'content_type' => $comment->content_type, 'content_id' => $comment->content_id, 'parent_id' => $comment->parent_id, 'author' => $comment->author_type ? ['type' => $comment->author_type, 'id' => $comment->author_id] : ['type' => 'guest', 'name' => $comment->guest_name, 'email' => $comment->guest_email], 'body' => $comment->body, 'status' => $comment->status, 'report_count' => $comment->report_count, 'created_at' => optional($comment->created_at)->toIso8601String(), 'deleted_at' => optional($comment->deleted_at)->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function messageData(Message $message): array
    {
        return ['id' => $message->getKey(), 'sender_name' => $message->sender_name, 'sender_email' => $message->sender_email, 'subject' => $message->subject, 'body' => $message->body, 'status' => $message->status, 'assigned_type' => $message->assigned_type, 'assigned_id' => $message->assigned_id, 'replied_at' => optional($message->replied_at)->toIso8601String(), 'created_at' => optional($message->created_at)->toIso8601String(), 'replies' => $message->replies->map(fn ($reply): array => ['id' => $reply->getKey(), 'body' => $reply->body, 'delivery_status' => $reply->delivery_status, 'created_at' => optional($reply->created_at)->toIso8601String()])->values()];
    }

    /** @param \Illuminate\Contracts\Pagination\LengthAwarePaginator $page */
    private function pageMeta($page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }
}
