<?php

namespace App\Policies;

use App\Models\Agent;
use App\Models\User;
use App\Services\AuthorizationService;

class AgentPolicy
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    public function view(User|Agent $actor, Agent $target): bool
    {
        return $this->authorization->allows($actor, 'agents.view');
    }

    public function update(User|Agent $actor, Agent $target): bool
    {
        return $this->authorization->allows($actor, 'agents.update');
    }

    public function suspend(User|Agent $actor, Agent $target): bool
    {
        return $this->authorization->allows($actor, 'agents.suspend');
    }

    public function delete(User|Agent $actor, Agent $target): bool
    {
        return $this->authorization->allows($actor, 'agents.delete');
    }
}
