<?php

namespace App\Policies;

use App\Models\Agent;
use App\Models\User;
use App\Services\AuthorizationService;

class UserPolicy
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    public function view(User|Agent $actor, User $target): bool
    {
        return $this->authorization->allows($actor, 'users.view');
    }

    public function update(User|Agent $actor, User $target): bool
    {
        return $this->authorization->allows($actor, 'users.update');
    }

    public function suspend(User|Agent $actor, User $target): bool
    {
        return $this->authorization->allows($actor, 'users.suspend');
    }

    public function delete(User|Agent $actor, User $target): bool
    {
        return $this->authorization->allows($actor, 'users.delete');
    }
}
