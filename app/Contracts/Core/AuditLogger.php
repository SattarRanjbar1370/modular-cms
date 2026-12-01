<?php

namespace App\Contracts\Core;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

interface AuditLogger
{
    /** @param array<string, mixed> $metadata */
    public function record(string $action, User|Agent|null $actor = null, ?Model $target = null, array $metadata = []): AuditLog;
}
