<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SecurityEventService
{
    public function record(string $event, User|Agent|null $actor = null, bool $success = true, array $metadata = [], ?Model $subject = null, ?Request $request = null): SecurityEvent
    {
        $request ??= app()->bound('request') ? app(Request::class) : null;

        return SecurityEvent::create([
            'id' => (string) Str::uuid(),
            'actor_type' => $actor ? $this->actorType($actor) : null,
            'actor_id' => $actor?->getAuthIdentifier(),
            'event' => $event,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'request_id' => $request?->attributes->get('request_id'),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'success' => $success,
            'metadata' => $this->safeMetadata($metadata),
            'created_at' => now(),
        ]);
    }

    public function audit(string $action, User|Agent|null $actor = null, ?Model $target = null, array $metadata = [], ?Request $request = null): AuditLog
    {
        $request ??= app()->bound('request') ? app(Request::class) : null;

        return AuditLog::create([
            'actor_type' => $actor ? $this->actorType($actor) : null,
            'actor_id' => $actor?->getAuthIdentifier(),
            'action' => $action,
            'target_type' => $target ? $target::class : null,
            'target_id' => $target?->getKey(),
            'request_id' => $request?->attributes->get('request_id'),
            'metadata' => $this->safeMetadata($metadata),
        ]);
    }

    private function actorType(User|Agent $actor): string
    {
        return $actor instanceof User ? 'human' : 'agent';
    }

    private function safeMetadata(array $metadata): array
    {
        $sensitiveKeys = ['password', 'password_confirmation', 'token', 'token_hash', 'plain_text_token', 'secret', 'recovery_codes', 'authorization', 'otp', 'code'];

        $sanitize = function (mixed $value) use (&$sanitize, $sensitiveKeys): mixed {
            if (! is_array($value)) {
                return $value;
            }
            $result = [];
            foreach ($value as $key => $nestedValue) {
                if (in_array(strtolower((string) $key), $sensitiveKeys, true)) {
                    continue;
                }
                $result[$key] = $sanitize($nestedValue);
            }

            return $result;
        };

        return $sanitize($metadata);
    }
}
