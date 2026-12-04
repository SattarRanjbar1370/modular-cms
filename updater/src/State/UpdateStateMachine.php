<?php

declare(strict_types=1);

namespace Updater\State;

use InvalidArgumentException;

final class UpdateStateMachine
{
    public const STATES = ['idle', 'checking', 'update_available', 'receiving_upload', 'downloading', 'verifying', 'backup_pending', 'ready', 'applying', 'health_check', 'completed', 'failed', 'recovery_required', 'rolled_back'];

    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'idle' => ['checking', 'receiving_upload'],
        'checking' => ['idle', 'update_available', 'failed'],
        'update_available' => ['checking', 'downloading', 'idle', 'failed'],
        'receiving_upload' => ['verifying', 'failed', 'recovery_required'],
        'downloading' => ['verifying', 'failed', 'recovery_required'],
        'verifying' => ['backup_pending', 'failed', 'recovery_required'],
        'backup_pending' => ['ready', 'failed', 'recovery_required'],
        'ready' => ['applying', 'failed', 'recovery_required'],
        'applying' => ['health_check', 'failed', 'recovery_required'],
        'health_check' => ['completed', 'failed', 'recovery_required'],
        'completed' => ['checking'],
        'failed' => ['checking', 'recovery_required', 'idle'],
        'recovery_required' => ['rolled_back', 'failed'],
        'rolled_back' => ['idle', 'checking'],
    ];

    /** @var list<string> */
    private array $history = ['idle'];

    public function __construct(private string $state = 'idle')
    {
        if (! in_array($state, self::STATES, true)) {
            throw new InvalidArgumentException('Unknown updater state.');
        }
        $this->history = [$state];
    }

    public function current(): string
    {
        return $this->state;
    }

    public function canTransitionTo(string $state): bool
    {
        return in_array($state, self::TRANSITIONS[$this->state] ?? [], true);
    }

    public function transition(string $state): void
    {
        if (! $this->canTransitionTo($state)) {
            throw new InvalidArgumentException("Invalid updater state transition: {$this->state} -> {$state}.");
        }
        $this->state = $state;
        $this->history[] = $state;
    }

    /** @return list<string> */
    public function history(): array
    {
        return $this->history;
    }
}
