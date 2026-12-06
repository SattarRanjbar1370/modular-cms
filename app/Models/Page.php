<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'slug', 'body', 'body_format', 'author_type', 'author_id', 'status', 'published_snapshot', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'is_homepage', 'show_in_navigation', 'sort_order', 'published_at', 'scheduled_at', 'parent_id', 'lock_version', 'revision_version'])]
class Page extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'published_snapshot' => 'array',
            'is_homepage' => 'boolean',
            'show_in_navigation' => 'boolean',
            'published_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'deleted_at' => 'datetime',
            'status' => ContentStatus::class,
        ];
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(ContentRevision::class, 'revisionable');
    }

    /** @return array<string, mixed> */
    public function publicPayload(): array
    {
        return $this->published_snapshot ?: [
            'title' => $this->title,
            'slug' => $this->slug,
            'body' => $this->body,
            'body_format' => $this->body_format,
            'featured_media_reference' => $this->featured_media_reference,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'canonical_url' => $this->canonical_url,
            'meta_robots' => $this->meta_robots,
            'og_title' => $this->og_title,
            'og_description' => $this->og_description,
            'og_image_url' => $this->og_image_url,
            'is_homepage' => $this->is_homepage,
            'show_in_navigation' => $this->show_in_navigation,
            'sort_order' => $this->sort_order,
        ];
    }
}
