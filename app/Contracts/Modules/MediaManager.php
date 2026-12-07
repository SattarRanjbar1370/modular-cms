<?php

namespace App\Contracts\Modules;

use App\Models\Agent;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Http\UploadedFile;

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

    /** @return array<string, mixed> */
    public function upload(UploadedFile $file, User|Agent $actor, ?string $category = null): array;

    /** @return array<string, mixed> */
    public function present(MediaAsset $asset): array;

    public function delete(string $mediaId, User|Agent $actor): void;

    public function storageUsageBytes(?array $mediaIds = null): int;

    public function maxUploadBytes(): int;
}
