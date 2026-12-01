<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class UserAccountService
{
    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly SecurityEventService $events,
    ) {}

    public function create(User|Agent $actor, array $attributes): User
    {
        $this->assert($actor, 'users.create');
        $user = User::create([
            'name' => $attributes['name'],
            'email' => $attributes['email'],
            'password' => Hash::make($attributes['password']),
            'status' => 'active',
            'access_expires_at' => $attributes['access_expires_at'] ?? null,
        ]);
        $this->events->audit('user.created', $actor, $user);

        return $user;
    }

    public function suspend(User|Agent $actor, User $target): void
    {
        $this->assert($actor, 'users.suspend');
        if (app(OwnershipService::class)->isOwner($target)) {
            throw new RuntimeException('The system owner cannot be suspended.');
        }

        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['status' => 'suspended', 'suspended_at' => now()])->save();
            $target->apiTokens()->update(['revoked_at' => now()]);
            DB::table('sessions')->where('user_id', $target->getKey())->delete();
            $this->events->audit('user.suspended', $actor, $target);
        });
    }

    public function activate(User|Agent $actor, User $target): void
    {
        $this->assert($actor, 'users.update');
        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['status' => 'active', 'suspended_at' => null])->save();
            $this->events->audit('user.activated', $actor, $target);
        });
    }

    public function disable(User|Agent $actor, User $target): void
    {
        $this->assert($actor, 'users.delete');
        if (app(OwnershipService::class)->isOwner($target)) {
            throw new RuntimeException('The system owner cannot be disabled.');
        }
        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['status' => 'disabled'])->save();
            $target->apiTokens()->update(['revoked_at' => now()]);
            DB::table('sessions')->where('user_id', $target->getKey())->delete();
            $this->events->audit('user.disabled', $actor, $target);
        });
    }

    private function assert(User|Agent $actor, string $permission): void
    {
        if (! $this->authorization->allows($actor, $permission)) {
            throw new RuntimeException('The actor is not authorized for this user operation.');
        }
    }
}
