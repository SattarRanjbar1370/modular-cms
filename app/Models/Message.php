<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['sender_name', 'sender_email', 'subject', 'body', 'status', 'assigned_type', 'assigned_id', 'source_ip_hash', 'replied_at', 'archived_at'])]
class Message extends Model
{
    protected function casts(): array
    {
        return ['replied_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    public function assignee(): MorphTo
    {
        return $this->morphTo();
    }

    public function replies(): HasMany
    {
        return $this->hasMany(MessageReply::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(MessageEvent::class);
    }
}
