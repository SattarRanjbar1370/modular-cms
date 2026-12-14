<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['content_type', 'content_id', 'parent_id', 'author_type', 'author_id', 'guest_name', 'guest_email', 'body', 'status', 'report_count', 'moderated_at', 'moderated_by_type', 'moderated_by_id'])]
class Comment extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['moderated_at' => 'datetime', 'deleted_at' => 'datetime'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function moderator(): MorphTo
    {
        return $this->morphTo('moderated_by');
    }
}
