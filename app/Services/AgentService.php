<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class AgentService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SecurityEventService $events,
    ) {}

    public function create(User|Agent $actor, array $attributes): Agent
    {
        $this->assert($actor, 'agents.create');
        $agent = Agent::create([
            'identifier' => $attributes['identifier'] ?? Str::lower((string) Str::uuid()),
            'name' => $attributes['name'],
            'description' => $attributes['description'] ?? null,
            'provider' => $attributes['provider'] ?? null,
            'responsible_user_id' => $attributes['responsible_user_id'] ?? ($actor instanceof User ? $actor->getKey() : null),
            'status' => 'active',
            'access_expires_at' => $attributes['access_expires_at'] ?? null,
            'rate_limit_per_minute' => $attributes['rate_limit_per_minute'] ?? 60,
            'operation_limit' => $attributes['operation_limit'] ?? null,
            'operation_window_seconds' => $attributes['operation_window_seconds'] ?? null,
            'allowed_ips' => $attributes['allowed_ips'] ?? null,
        ]);
        $this->events->audit('agent.created', $actor, $agent);

        return $agent;
    }

    public function suspend(User|Agent $actor, Agent $target): void
    {
        $this->assert($actor, 'agents.suspend');
        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['status' => 'suspended', 'suspended_at' => now()])->save();
            $target->apiTokens()->update(['revoked_at' => now()]);
            $this->events->audit('agent.suspended', $actor, $target);
        });
    }

    public function activate(User|Agent $actor, Agent $target): void
    {
        $this->assert($actor, 'agents.update');
        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['status' => 'active', 'suspended_at' => null])->save();
            $this->events->audit('agent.activated', $actor, $target);
        });
    }

    private function assert(User|Agent $actor, string $permission): void
    {
        if (! $this->authorization->allows($actor, $permission)) {
            throw new RuntimeException('The actor is not authorized for this agent operation.');
        }
    }
}
