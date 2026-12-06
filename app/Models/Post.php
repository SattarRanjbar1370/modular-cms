<?php

namespace App\Models;

use App\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'slug', 'excerpt', 'body', 'body_format', 'author_type', 'author_id', 'status', 'published_snapshot', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'comments_enabled', 'is_featured', 'published_at', 'scheduled_at', 'lock_version', 'revision_version'])]
class Post extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'published_snapshot' => 'array',
            'comments_enabled' => 'boolean',
            'is_featured' => 'boolean',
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

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_post');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'post_tag');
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
            'excerpt' => $this->excerpt,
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
            'comments_enabled' => $this->comments_enabled,
            'is_featured' => $this->is_featured,
        ];
    }
}
