<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['id', 'owner_type', 'owner_id', 'checksum', 'original_name', 'mime_type', 'size', 'optimized_size', 'width', 'height', 'storage_path', 'original_path', 'thumbnail_path', 'title', 'description', 'alt_text', 'category', 'visibility'])]
class MediaAsset extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'optimized_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }
}
