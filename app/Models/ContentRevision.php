<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable(['revisionable_type', 'revisionable_id', 'version', 'snapshot', 'change_summary', 'editor_type', 'editor_id'])]
class ContentRevision extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    public function revisionable(): MorphTo
    {
        return $this->morphTo();
    }

    public function editor(): MorphTo
    {
        return $this->morphTo(null, 'editor_type', 'editor_id');
    }
}
