<?php

namespace App\Services;

use App\Models\Page;
use App\Models\Post;

class ContentPresenter
{
    /** @return array<string, mixed> */
    public function present(Post|Page $content): array
    {
        $payload = [
            'id' => $content->getKey(),
            'type' => $content instanceof Post ? 'post' : 'page',
            'title' => $content->title,
            'slug' => $content->slug,
            'body' => $content->body,
            'body_format' => $content->body_format,
            'author_type' => $content->author_type,
            'author_id' => $content->author_id,
            'status' => $content->status->value,
            'featured_media_reference' => $content->featured_media_reference,
            'meta_title' => $content->meta_title,
            'meta_description' => $content->meta_description,
            'canonical_url' => $content->canonical_url,
            'meta_robots' => $content->meta_robots,
            'og_title' => $content->og_title,
            'og_description' => $content->og_description,
            'og_image_url' => $content->og_image_url,
            'published_at' => $content->published_at,
            'scheduled_at' => $content->scheduled_at,
            'lock_version' => $content->lock_version,
            'deleted_at' => $content->deleted_at,
        ];
        if ($content instanceof Post) {
            $payload['excerpt'] = $content->excerpt;
            $payload['comments_enabled'] = $content->comments_enabled;
            $payload['is_featured'] = $content->is_featured;
            $payload['category_ids'] = $content->relationLoaded('categories') ? $content->categories->modelKeys() : $content->categories()->pluck('categories.id')->all();
            $payload['tag_ids'] = $content->relationLoaded('tags') ? $content->tags->modelKeys() : $content->tags()->pluck('tags.id')->all();
        } else {
            $payload['is_homepage'] = $content->is_homepage;
            $payload['show_in_navigation'] = $content->show_in_navigation;
            $payload['sort_order'] = $content->sort_order;
            $payload['parent_id'] = $content->parent_id;
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public function public(Post|Page $content): array
    {
        return [
            'id' => $content->getKey(),
            'type' => $content instanceof Post ? 'post' : 'page',
            'status' => 'published',
            'published_at' => $content->published_at,
            ...$content->publicPayload(),
        ];
    }
}
