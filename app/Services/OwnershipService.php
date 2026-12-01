<?php

namespace App\Services;

use App\Models\SiteOwner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OwnershipService
{
    public function __construct(private readonly SecurityEventService $events) {}

    public function isOwner(User $user): bool
    {
        return SiteOwner::query()->whereKey(1)->where('user_id', $user->getKey())->exists();
    }

    public function establish(User $owner): SiteOwner
    {
        if (! $owner->isAccessActive()) {
            throw new RuntimeException('The owner account must be active.');
        }

        return DB::transaction(function () use ($owner): SiteOwner {
            if (SiteOwner::query()->lockForUpdate()->exists()) {
                throw new RuntimeException('This installation already has an owner.');
            }

            $record = SiteOwner::create(['id' => 1, 'user_id' => $owner->getKey()]);
            $this->events->record('ownership.established', $owner, true, [], $owner);

            return $record;
        });
    }

    public function transfer(User $currentOwner, User $newOwner): void
    {
        if (! $this->isOwner($currentOwner)) {
            throw new RuntimeException('Only the current owner can transfer ownership.');
        }
        if (! $newOwner->isAccessActive()) {
            throw new RuntimeException('The new owner account must be active.');
        }
        if ($currentOwner->is($newOwner)) {
            throw new RuntimeException('The new owner must be a different human account.');
        }

        DB::transaction(function () use ($currentOwner, $newOwner): void {
            $record = SiteOwner::query()->lockForUpdate()->find(1);
            if (! $record || (int) $record->user_id !== (int) $currentOwner->getKey()) {
                throw new RuntimeException('The current owner record is invalid.');
            }

            $record->update(['user_id' => $newOwner->getKey()]);
            $this->events->record('ownership.transferred', $currentOwner, true, ['new_owner_id' => $newOwner->getKey()], $newOwner);
            $this->events->audit('ownership.transferred', $currentOwner, $newOwner, ['new_owner_id' => $newOwner->getKey()]);
        });
    }
}
