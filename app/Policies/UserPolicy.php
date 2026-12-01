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
        return $this->authorization->allows($actor, 'users.view', null, 'user', (string) $target->getKey());
    }

    public function update(User|Agent $actor, User $target): bool
    {
        return $this->authorization->allows($actor, 'users.update', null, 'user', (string) $target->getKey());
    }

    public function suspend(User|Agent $actor, User $target): bool
    {
        return $this->authorization->allows($actor, 'users.suspend', null, 'user', (string) $target->getKey());
    }

    public function delete(User|Agent $actor, User $target): bool
    {
        return $this->authorization->allows($actor, 'users.delete', null, 'user', (string) $target->getKey());
    }
}
