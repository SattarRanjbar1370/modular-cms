<?php

namespace App\Policies;

use App\Models\Agent;
use App\Models\Category;
use App\Models\User;
use App\Services\ContentAuthorizationService;

class CategoryPolicy
{
    public function view(User|Agent $actor): bool
    {
        return app(ContentAuthorizationService::class)->can($actor, 'categories', 'view');
    }

    public function update(User|Agent $actor, Category $category): bool
    {
        return app(ContentAuthorizationService::class)->can($actor, 'categories', 'update', $category);
    }

    public function delete(User|Agent $actor, Category $category): bool
    {
        return app(ContentAuthorizationService::class)->can($actor, 'categories', 'delete', $category);
    }
}
