<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['content_type', 'content_id', 'old_slug', 'target_slug'])]
class ContentSlugRedirect extends Model {}
