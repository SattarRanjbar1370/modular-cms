<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['message_id', 'author_type', 'author_id', 'body', 'delivery_status', 'sent_at'])]
class MessageReply extends Model
{
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }
}
