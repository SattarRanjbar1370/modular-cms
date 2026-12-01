<?php

namespace App\Policies;

use App\Models\Agent;
use App\Models\Tag;
use App\Models\User;
use App\Services\ContentAuthorizationService;

class TagPolicy
{
    public function view(User|Agent $actor): bool
    {
        return app(ContentAuthorizationService::class)->can($actor, 'tags', 'view');
    }

    public function update(User|Agent $actor, Tag $tag): bool
    {
        return app(ContentAuthorizationService::class)->can($actor, 'tags', 'update', $tag);
    }

    public function delete(User|Agent $actor, Tag $tag): bool
    {
        return app(ContentAuthorizationService::class)->can($actor, 'tags', 'delete', $tag);
    }
}
