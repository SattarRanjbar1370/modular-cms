<?php

namespace App\Contracts\Modules;

use App\Models\Agent;
use App\Models\User;

interface MessageManager
{
    /** @param array<string, mixed> $payload */
    public function receive(User|Agent|null $actor, array $payload): string;

    public function assign(User|Agent $actor, string $messageId, User|Agent $assignee): void;

    public function reply(User|Agent $actor, string $messageId, string $body): string;

    public function markRead(User|Agent $actor, string $messageId): void;

    public function archive(User|Agent $actor, string $messageId): void;

    public function authorize(User|Agent $actor, string $messageId, string $action): bool;
}
