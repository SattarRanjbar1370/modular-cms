<?php

namespace App\Support;

final class ContentSchema
{
    /** @return array<string, list<string>> */
    public static function tables(): array
    {
        return [
            'categories' => ['name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'parent_id', 'lock_version'],
            'tags' => ['name', 'slug', 'description', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'lock_version'],
            'posts' => ['title', 'slug', 'excerpt', 'body', 'body_format', 'author_type', 'author_id', 'status', 'published_snapshot', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'comments_enabled', 'is_featured', 'published_at', 'scheduled_at', 'lock_version', 'revision_version'],
            'pages' => ['title', 'slug', 'body', 'body_format', 'author_type', 'author_id', 'status', 'published_snapshot', 'featured_media_reference', 'meta_title', 'meta_description', 'canonical_url', 'meta_robots', 'og_title', 'og_description', 'og_image_url', 'is_homepage', 'show_in_navigation', 'sort_order', 'parent_id', 'published_at', 'scheduled_at', 'lock_version', 'revision_version'],
            'category_post' => ['post_id', 'category_id'],
            'post_tag' => ['post_id', 'tag_id'],
            'content_revisions' => ['revisionable_type', 'revisionable_id', 'version', 'snapshot', 'change_summary', 'editor_type', 'editor_id'],
            'content_slug_redirects' => ['content_type', 'content_id', 'old_slug', 'target_slug'],
            'idempotency_keys' => ['key', 'actor_type', 'actor_id', 'operation', 'request_hash', 'response_body', 'status_code', 'expires_at'],
        ];
    }
}
