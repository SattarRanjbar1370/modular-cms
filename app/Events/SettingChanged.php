<?php

namespace App\Events;

use App\Models\Setting;

final readonly class SettingChanged
{
    public function __construct(
        public Setting $setting,
        public ?string $oldValueHash,
        public ?string $newValueHash,
        public ?string $actorType,
        public ?int $actorId,
    ) {}
}
