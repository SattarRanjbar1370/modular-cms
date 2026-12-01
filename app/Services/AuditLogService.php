<?php

namespace App\Services;

use App\Contracts\Core\AuditLogger;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogService implements AuditLogger
{
    public function __construct(private readonly SecurityEventService $events) {}

    public function record(string $action, User|Agent|null $actor = null, ?Model $target = null, array $metadata = []): AuditLog
    {
        return $this->events->audit($action, $actor, $target, $metadata);
    }
}
