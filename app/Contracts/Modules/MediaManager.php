<?php

namespace App\Contracts\Modules;

use App\Models\Agent;
use App\Models\User;

interface MediaManager
{
    /** @param array<string, mixed> $metadata */
    public function register(string $mediaId, User|Agent $owner, array $metadata): array;

    /** @return array<string, mixed>|null */
    public function find(string $mediaId): ?array;

    /** @param array<string, mixed> $metadata */
    public function update(string $mediaId, User|Agent $actor, array $metadata): array;

    public function authorize(User|Agent $actor, string $mediaId, string $action): bool;

    /** @return list<array{type: string, id: int|string}> */
    public function usages(string $mediaId): array;

    public function canDelete(User|Agent $actor, string $mediaId): bool;
}
