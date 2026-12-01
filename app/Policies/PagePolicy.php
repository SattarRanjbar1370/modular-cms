<?php

namespace App\Policies;

use App\Models\Agent;
use App\Models\Page;
use App\Models\User;
use App\Services\ContentAuthorizationService;

class PagePolicy
{
    public function view(User|Agent $actor, Page $page): bool
    {
        return app(ContentAuthorizationService::class)->canView($actor, $page);
    }

    public function update(User|Agent $actor, Page $page): bool
    {
        return app(ContentAuthorizationService::class)->canUpdate($actor, $page, $page->status?->value === 'published' || $page->published_snapshot !== null);
    }

    public function delete(User|Agent $actor, Page $page): bool
    {
        return app(ContentAuthorizationService::class)->canDelete($actor, $page);
    }
}
