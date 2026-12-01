<?php

namespace App\Services;

use App\Enums\ContentStatus;
use App\Models\Agent;
use App\Models\Category;
use App\Models\Page;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ContentAuthorizationService
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'draft' => ['pending_review', 'scheduled', 'published'],
        'pending_review' => ['draft', 'approved', 'scheduled', 'published'],
        'approved' => ['draft', 'scheduled', 'published'],
        'scheduled' => ['draft', 'published'],
        'published' => ['archived'],
        'archived' => ['draft'],
    ];

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function can(User|Agent $actor, string $domain, string $action, ?Model $resource = null): bool
    {
        [$type, $id] = $resource ? $this->resource($resource) : [null, null];

        return $this->authorization->allows($actor, $domain.'.'.$action, null, $type, $id);
    }

    public function canView(User|Agent $actor, Post|Page $content): bool
    {
        if ($content->status === ContentStatus::Published) {
            return $this->can($actor, $this->domain($content), 'view', $content);
        }

        return $this->can($actor, $this->domain($content), 'view-drafts', $content);
    }

    public function canCreate(User|Agent $actor, Post|Page $content): bool
    {
        return $this->can($actor, $this->domain($content), 'create');
    }

    public function canUpdate(User|Agent $actor, Post|Page $content, bool $publishedChange = false): bool
    {
        $domain = $this->domain($content);
        $isAuthor = $this->isAuthor($actor, $content);
        $updateAllowed = $this->can($actor, $domain, $isAuthor ? 'update-own' : 'update-others', $content)
            || $this->can($actor, $domain, 'update', $content);
        if (! $updateAllowed) {
            return false;
        }

        return ! $publishedChange || $this->can($actor, $domain, 'update-published', $content);
    }

    public function canTransition(User|Agent $actor, Post|Page $content, ContentStatus $target): bool
    {
        $domain = $this->domain($content);
        if (! in_array($target->value, self::TRANSITIONS[$content->status->value] ?? [], true)) {
            return false;
        }

        return match ($target) {
            ContentStatus::Draft => $this->canUpdate($actor, $content),
            ContentStatus::PendingReview => $this->can($actor, $domain, 'submit-review', $content),
            ContentStatus::Approved => $this->can($actor, $domain, 'approve', $content),
            ContentStatus::Scheduled => $this->can($actor, $domain, 'schedule', $content),
            ContentStatus::Published => $this->can($actor, $domain, 'publish', $content),
            ContentStatus::Archived => $this->can($actor, $domain, 'unpublish', $content),
        };
    }

    /** @return list<string>|null */
    public function resourceScopeIds(User|Agent $actor, string $domain, string $action): ?array
    {
        $resourceType = $domain === 'posts' ? 'post' : 'page';

        return $this->authorization->resourceScopeIds($actor, $domain.'.'.$action, $resourceType);
    }

    public function canDelete(User|Agent $actor, Post|Page $content, bool $permanent = false): bool
    {
        return $this->can($actor, $this->domain($content), $permanent ? 'force-delete' : 'delete', $content);
    }

    public function canRestore(User|Agent $actor, Post|Page $content): bool
    {
        return $this->can($actor, $this->domain($content), 'restore', $content);
    }

    public function canViewRevisions(User|Agent $actor, Post|Page $content): bool
    {
        return $this->can($actor, $this->domain($content), 'revisions-view', $content);
    }

    public function canRestoreRevision(User|Agent $actor, Post|Page $content): bool
    {
        return $this->can($actor, $this->domain($content), 'revisions-restore', $content)
            && $this->canUpdate($actor, $content);
    }

    public function isAuthor(User|Agent $actor, Post|Page $content): bool
    {
        return $content->author_type === $actor->getMorphClass()
            && (int) $content->author_id === (int) $actor->getAuthIdentifier();
    }

    public function domain(Post|Page|Category|Tag $resource): string
    {
        return match (true) {
            $resource instanceof Post => 'posts',
            $resource instanceof Page => 'pages',
            $resource instanceof Category => 'categories',
            default => 'tags',
        };
    }

    /** @return array{0: string, 1: string} */
    private function resource(Model $resource): array
    {
        $type = match (true) {
            $resource instanceof Post => 'post',
            $resource instanceof Page => 'page',
            $resource instanceof Category => 'category',
            default => 'tag',
        };

        return [$type, (string) $resource->getKey()];
    }
}
