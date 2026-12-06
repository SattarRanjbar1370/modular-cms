<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'lock_version'])]
class Tag extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['deleted_at' => 'datetime'];
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_tag');
    }
}
