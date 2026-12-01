<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IdempotencyService
{
    /** @param array<string, mixed> $requestPayload */
    public function execute(User|Agent $actor, string $operation, ?string $key, array $requestPayload, callable $callback): array
    {
        if ($key === null || trim($key) === '') {
            return ['replayed' => false, ...$callback()];
        }
        $key = trim($key);
        if (strlen($key) > 100) {
            throw new InvalidArgumentException('The Idempotency-Key is too long.');
        }
        $requestHash = hash('sha256', json_encode($requestPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $actorType = $actor->getMorphClass();
        $actorId = (int) $actor->getAuthIdentifier();

        return DB::transaction(function () use ($actorType, $actorId, $operation, $key, $requestHash, $callback): array {
            $existing = IdempotencyKey::query()
                ->where('key', $key)
                ->where('actor_type', $actorType)
                ->where('actor_id', $actorId)
                ->where('operation', $operation)
                ->lockForUpdate()
                ->first();
            if ($existing && $existing->expires_at->isFuture()) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new IdempotencyConflictException('The Idempotency-Key was reused with a different request.');
                }

                return ['replayed' => true, 'status' => $existing->status_code, 'body' => $existing->response_body];
            }
            $existing?->delete();
            $result = $callback();
            if (! isset($result['status'], $result['body']) || ! is_array($result['body'])) {
                throw new InvalidArgumentException('The idempotent operation returned an invalid response.');
            }
            IdempotencyKey::query()->create([
                'key' => $key,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'operation' => $operation,
                'request_hash' => $requestHash,
                'response_body' => $result['body'],
                'status_code' => $result['status'],
                'expires_at' => now()->addHours((int) config('content.idempotency_ttl_hours', 24)),
            ]);

            return ['replayed' => false, ...$result];
        });
    }
}
