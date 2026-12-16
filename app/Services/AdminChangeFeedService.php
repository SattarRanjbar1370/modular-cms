<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use Updater\Path\DocumentRootResolver;
use Updater\Path\PathValidator;

final class AdminChangeFeedService
{
    /** @var array<string, string> */
    private const PERMISSIONS = [
        'posts' => 'posts.view',
        'pages' => 'pages.view',
        'categories' => 'categories.view',
        'tags' => 'tags.view',
        'media' => 'media.view',
        'galleries' => 'gallery.view',
        'comments' => 'comments.view',
        'messages' => 'messages.view',
        'users' => 'users.view',
        'agents' => 'agents.view',
        'access' => 'roles.view',
        'tokens' => 'tokens.view',
        'settings' => 'settings.view',
        'updates' => 'updates.view',
        'system' => 'system.view',
        'security' => 'audit.view',
    ];

    /** @var list<string> */
    private const ACTION_PREFIXES = [
        'post.', 'page.', 'content.', 'category.', 'tag.', 'media.', 'gallery.',
        'comment.', 'message.', 'user.', 'agent.', 'access.', 'api_token.',
        'setting.', 'two_factor.', 'ownership.', 'module.', 'system.', 'updater.',
    ];

    /** @var array<string, array<string, bool>> */
    private array $allowedDomainCache = [];

    public function __construct(private readonly AuthorizationService $authorization) {}

    public function canPoll(User|Agent $actor): bool
    {
        return $this->allowedDomains($actor) !== [];
    }

    /**
     * @return array{cursor:int,has_more:bool,changes:list<array{domain:string,action:string,occurred_at:string|null}>}
     */
    public function poll(User|Agent $actor, int $cursor = 0, int $limit = 50): array
    {
        $limit = max(1, min($limit, 50));
        $allowedDomains = $this->allowedDomains($actor);
        $patterns = $this->visiblePatterns($allowedDomains);
        if ($patterns === []) {
            return ['cursor' => max(0, $cursor), 'has_more' => false, 'changes' => []];
        }

        $batchSize = min(200, max($limit * 4, $limit));
        $logs = AuditLog::query()
            ->where('id', '>', max(0, $cursor))
            ->where(function (Builder $query) use ($patterns): void {
                foreach ($patterns as $pattern) {
                    $query->orWhere('action', 'like', $pattern);
                }
            })
            ->orderBy('id')
            ->limit($batchSize)
            ->get(['id', 'action', 'target_type', 'created_at']);

        $nextCursor = max(0, $cursor);
        $changes = [];
        foreach ($logs as $log) {
            $nextCursor = max($nextCursor, (int) $log->getKey());
            $classified = $this->classify((string) $log->action, $log->target_type);
            if ($classified === null || ! ($allowedDomains[$classified['domain']] ?? false)) {
                continue;
            }
            $changes[] = [
                'domain' => $classified['domain'],
                'action' => $classified['action'],
                'occurred_at' => $log->created_at?->toIso8601String(),
            ];
            if (count($changes) >= $limit) {
                break;
            }
        }

        return [
            'cursor' => $nextCursor,
            'has_more' => $logs->count() >= $batchSize,
            'changes' => $changes,
            ...(($allowedDomains['updates'] ?? false) ? ['updater_revision' => $this->updaterRevision()] : []),
        ];
    }

    private function updaterRevision(): ?string
    {
        $directory = (string) config('updater.operations_path', storage_path('updater/operations'));
        try {
            DocumentRootResolver::assertOutside(base_path(), $directory, public_path());
            PathValidator::assertNoSymlinkComponents($directory);
            $files = is_dir($directory) ? (glob(rtrim($directory, '\\/').'/*.json') ?: []) : [];
            usort($files, static fn (string $a, string $b): int => (int) @filemtime($b) <=> (int) @filemtime($a) ?: strcmp($a, $b));
            $revisions = [];
            foreach (array_slice($files, 0, 20) as $file) {
                if (is_link($file) || ! is_file($file) || (int) @filesize($file) > 1024 * 1024) {
                    continue;
                }
                $data = json_decode((string) @file_get_contents($file), true);
                if (! is_array($data) || ! is_string($data['operation_id'] ?? null) || ! preg_match('/^[a-f0-9]{32}$/', $data['operation_id'])) {
                    continue;
                }
                $revisions[$data['operation_id']] = hash('sha256', (string) json_encode(array_intersect_key($data, array_flip(['status', 'updated_at', 'error_code', 'backup_path', 'mode']))));
            }
            ksort($revisions);

            return hash('sha256', json_encode($revisions, JSON_THROW_ON_ERROR));
        } catch (Throwable) {
            // A damaged independent operation must not break the panel feed.
            return null;
        }
    }

    /** @return list<string> */
    /** @param array<string, bool> $allowedDomains */
    private function visiblePatterns(array $allowedDomains): array
    {
        $patterns = [];
        foreach (self::ACTION_PREFIXES as $prefix) {
            if ($prefix === 'content.') {
                if (($allowedDomains['posts'] ?? false) || ($allowedDomains['pages'] ?? false)) {
                    $patterns[] = 'content.%';
                }

                continue;
            }
            $classified = $this->classify($prefix.'changed', null);
            if ($classified !== null && ($allowedDomains[$classified['domain']] ?? false)) {
                $patterns[] = $prefix.'%';
            }
        }

        return $patterns;
    }

    /** @return array<string, bool> */
    private function allowedDomains(User|Agent $actor): array
    {
        $token = app()->bound('request') ? request()->attributes->get('api_token') : null;
        $cacheKey = $actor->getMorphClass().':'.$actor->getAuthIdentifier().':'.($token?->getKey() ?? 'web');
        if (isset($this->allowedDomainCache[$cacheKey])) {
            return $this->allowedDomainCache[$cacheKey];
        }

        $allowed = [];
        foreach (self::PERMISSIONS as $domain => $permission) {
            if ($this->authorization->allows($actor, $permission)) {
                $allowed[$domain] = true;
            }
        }

        return $this->allowedDomainCache[$cacheKey] = $allowed;
    }

    /** @return array{domain:string,action:string}|null */
    private function classify(string $action, ?string $targetType): ?array
    {
        $parts = explode('.', $action);
        $prefix = $parts[0] ?? '';
        $domain = match ($prefix) {
            'post' => 'posts',
            'page' => 'pages',
            'category' => 'categories',
            'tag' => 'tags',
            'media' => 'media',
            'gallery' => 'galleries',
            'comment' => 'comments',
            'message' => 'messages',
            'agent' => 'agents',
            'access' => 'access',
            'api_token' => 'tokens',
            'setting' => 'settings',
            'module', 'system' => 'system',
            'updater' => 'updates',
            'two_factor' => 'security',
            'ownership' => 'users',
            'user' => 'users',
            'content' => $this->contentDomain($targetType),
            default => null,
        };

        if ($domain === null) {
            return null;
        }

        return ['domain' => $domain, 'action' => $this->actionName($parts)];
    }

    private function contentDomain(?string $targetType): string
    {
        return is_a((string) $targetType, Page::class, true) ? 'pages' : 'posts';
    }

    /** @param list<string> $parts */
    private function actionName(array $parts): string
    {
        $verb = (string) end($parts);

        return match (true) {
            str_contains($verb, 'delet') => 'deleted',
            str_contains($verb, 'creat'), str_contains($verb, 'receiv') => 'created',
            str_contains($verb, 'updat'), str_contains($verb, 'chang'), str_contains($verb, 'moderat') => 'updated',
            str_contains($verb, 'restor') => 'restored',
            default => 'changed',
        };
    }
}
