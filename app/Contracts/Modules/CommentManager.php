<?php

namespace App\Contracts\Modules;

use App\Models\Agent;
use App\Models\User;

interface CommentManager
{
    /** @param array<string, mixed> $attributes */
    public function create(User|Agent|null $actor, string $contentType, int|string $contentId, array $attributes): string;

    /** @param array<string, mixed> $attributes */
    public function reply(User|Agent|null $actor, string $parentId, array $attributes): string;

    public function moderate(User|Agent $actor, string $commentId, string $decision): void;

    public function report(User|Agent|null $actor, string $commentId, string $reason): string;

    public function authorize(User|Agent $actor, string $commentId, string $action): bool;
}
