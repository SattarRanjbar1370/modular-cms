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
        return $this->authorization->allows($actor, 'agents.view', null, 'agent', (string) $target->getKey());
    }

    public function update(User|Agent $actor, Agent $target): bool
    {
        return $this->authorization->allows($actor, 'agents.update', null, 'agent', (string) $target->getKey());
    }

    public function suspend(User|Agent $actor, Agent $target): bool
    {
        return $this->authorization->allows($actor, 'agents.suspend', null, 'agent', (string) $target->getKey());
    }

    public function delete(User|Agent $actor, Agent $target): bool
    {
        return $this->authorization->allows($actor, 'agents.delete', null, 'agent', (string) $target->getKey());
    }
}
