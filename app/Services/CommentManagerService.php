<?php

namespace App\Services;

use App\Contracts\Core\AuditLogger;
use App\Contracts\Modules\CommentManager;
use App\Models\Agent;
use App\Models\Comment;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommentManagerService implements CommentManager
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User|Agent|null $actor, string $contentType, int|string $contentId, array $attributes): string
    {
        $content = $this->content($contentType, $contentId);
        if (! $content || $content->comments_enabled === false || $content->deleted_at !== null) {
            throw new InvalidArgumentException('Comments are not available for this content.');
        }
        if ($actor && ! $this->authorization->allows($actor, 'comments.create', null, $this->resourceType($content), (string) $content->getKey())) {
            throw new AuthorizationException('The actor cannot create comments for this content.');
        }
        if (! empty($attributes['website'])) {
            throw new InvalidArgumentException('The comment could not be accepted.');
        }

        $body = $this->plainText($attributes['body'] ?? null, 10000);
        $comment = new Comment([
            'content_type' => $this->resourceType($content),
            'content_id' => $content->getKey(),
            'author_type' => $actor ? $this->actorType($actor) : null,
            'author_id' => $actor?->getAuthIdentifier(),
            'guest_name' => $actor ? null : $this->plainText($attributes['guest_name'] ?? null, 150),
            'guest_email' => $actor ? null : $this->email($attributes['guest_email'] ?? null),
            'body' => $body,
            'status' => 'pending',
        ]);
        $comment->save();
        $this->audit->record('comment.created', $actor, $comment, ['content_type' => $comment->content_type, 'content_id' => $comment->content_id]);

        return (string) $comment->getKey();
    }

    public function reply(User|Agent|null $actor, string $parentId, array $attributes): string
    {
        if (! $actor) {
            throw new AuthorizationException('An authenticated actor is required to reply.');
        }
        $parent = Comment::query()->findOrFail($parentId);
        if (! $this->authorize($actor, $parentId, 'reply')) {
            throw new AuthorizationException('The actor cannot reply to this comment.');
        }

        return DB::transaction(function () use ($actor, $parent, $attributes): string {
            $reply = new Comment([
                'content_type' => $parent->content_type,
                'content_id' => $parent->content_id,
                'parent_id' => $parent->getKey(),
                'author_type' => $this->actorType($actor),
                'author_id' => $actor->getAuthIdentifier(),
                'body' => $this->plainText($attributes['body'] ?? null, 10000),
                'status' => 'pending',
            ]);
            $reply->save();
            $this->audit->record('comment.replied', $actor, $reply, ['parent_id' => $parent->getKey()]);

            return (string) $reply->getKey();
        });
    }

    public function moderate(User|Agent $actor, string $commentId, string $decision): void
    {
        if (! in_array($decision, ['approved', 'rejected', 'pending', 'spam'], true)) {
            throw new InvalidArgumentException('The moderation decision is invalid.');
        }
        if (! $this->authorize($actor, $commentId, 'moderate')) {
            throw new AuthorizationException('The actor cannot moderate this comment.');
        }
        DB::transaction(function () use ($actor, $commentId, $decision): void {
            $comment = Comment::query()->lockForUpdate()->findOrFail($commentId);
            $comment->forceFill([
                'status' => $decision,
                'moderated_at' => now(),
                'moderated_by_type' => $this->actorType($actor),
                'moderated_by_id' => $actor->getAuthIdentifier(),
            ])->save();
            $this->audit->record('comment.moderated', $actor, $comment, ['decision' => $decision]);
        });
    }

    public function report(User|Agent|null $actor, string $commentId, string $reason): string
    {
        $reason = $this->plainText($reason, 500);
        $comment = Comment::query()->findOrFail($commentId);
        $sourceHash = app()->bound('request') && request()->ip() ? hash_hmac('sha256', request()->ip(), (string) config('app.key')) : null;
        $reportId = (string) DB::transaction(function () use ($actor, $comment, $reason, $sourceHash): int {
            $reportId = (int) DB::table('comment_reports')->insertGetId([
                'comment_id' => $comment->getKey(),
                'reporter_type' => $actor ? $this->actorType($actor) : null,
                'reporter_id' => $actor?->getAuthIdentifier(),
                'reason' => $reason,
                'source_hash' => $sourceHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            Comment::query()->whereKey($comment->getKey())->increment('report_count');

            return $reportId;
        });
        $this->audit->record('comment.reported', $actor, $comment, ['report_id' => $reportId]);

        return $reportId;
    }

    public function authorize(User|Agent $actor, string $commentId, string $action): bool
    {
        $permission = match ($action) {
            'view' => 'comments.view',
            'reply', 'update' => 'comments.update',
            'moderate' => 'comments.approve',
            'delete' => 'comments.delete',
            'restore' => 'comments.update',
            default => 'comments.view',
        };

        return $this->authorization->allows($actor, $permission, null, 'comment', $commentId);
    }

    private function content(string $type, int|string $id): Post|Page|null
    {
        $model = match ($type) {
            'post', 'posts' => Post::class,
            'page', 'pages' => Page::class,
            default => null,
        };

        return $model ? $model::query()->find($id) : null;
    }

    private function resourceType(Model $content): string
    {
        return $content instanceof Post ? 'post' : 'page';
    }

    private function actorType(User|Agent $actor): string
    {
        return $actor instanceof User ? 'human' : 'agent';
    }

    private function plainText(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('Text input is required.');
        }
        $value = trim(strip_tags($value));
        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException('Text input is invalid.');
        }

        return $value;
    }

    private function email(mixed $value): string
    {
        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('A valid email is required.');
        }

        return mb_strtolower(trim($value));
    }
}
