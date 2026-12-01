<?php

namespace App\Policies;

use App\Models\Agent;
use App\Models\Post;
use App\Models\User;
use App\Services\ContentAuthorizationService;

class PostPolicy
{
    public function view(User|Agent $actor, Post $post): bool
    {
        return app(ContentAuthorizationService::class)->canView($actor, $post);
    }

    public function update(User|Agent $actor, Post $post): bool
    {
        return app(ContentAuthorizationService::class)->canUpdate($actor, $post, $post->status?->value === 'published' || $post->published_snapshot !== null);
    }

    public function delete(User|Agent $actor, Post $post): bool
    {
        return app(ContentAuthorizationService::class)->canDelete($actor, $post);
    }
}
