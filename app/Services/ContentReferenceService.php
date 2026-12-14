<?php

namespace App\Services;

use App\Models\Page;
use App\Models\Post;
use Illuminate\Support\Facades\DB;

class ContentReferenceService
{
    public function syncSnapshot(Post|Page $content, array $snapshot, string $field): void
    {
        $body = (string) ($snapshot['body'] ?? '');
        $bodyMediaIds = $this->ids($body, 'media');
        $this->syncBody($content, $body, $field);

        $type = $content instanceof Post ? 'posts' : 'pages';
        $id = (string) $content->getKey();
        $mediaIds = [];
        foreach (['featured_media_reference', 'og_image_url'] as $key) {
            $mediaIds = [...$mediaIds, ...$this->urlIds((string) ($snapshot[$key] ?? ''))];
        }
        $mediaIds = array_values(array_diff(array_unique($mediaIds), $bodyMediaIds));

        if ($mediaIds !== []) {
            DB::table('media_usages')->insert(array_map(fn (string $mediaId): array => [
                'media_id' => $mediaId,
                'resource_type' => $type,
                'resource_id' => $id,
                'field' => $field,
                'created_at' => now(),
                'updated_at' => now(),
            ], $mediaIds));
        }
    }

    public function syncBody(Post|Page $content, string $body, string $field): void
    {
        $type = $content instanceof Post ? 'posts' : 'pages';
        $id = (string) $content->getKey();
        DB::table('media_usages')->where('resource_type', $type)->where('resource_id', $id)->where('field', $field)->delete();
        DB::table('gallery_usages')->where('resource_type', $type)->where('resource_id', $id)->where('field', $field)->delete();

        $mediaIds = $this->ids($body, 'media');
        if ($mediaIds !== []) {
            DB::table('media_usages')->insert(array_map(fn (string $mediaId): array => [
                'media_id' => $mediaId,
                'resource_type' => $type,
                'resource_id' => $id,
                'field' => $field,
                'created_at' => now(),
                'updated_at' => now(),
            ], $mediaIds));
        }

        $galleryIds = $this->ids($body, 'gallery');
        if ($galleryIds !== []) {
            DB::table('gallery_usages')->insert(array_map(fn (string $galleryId): array => [
                'gallery_id' => $galleryId,
                'resource_type' => $type,
                'resource_id' => $id,
                'field' => $field,
                'created_at' => now(),
                'updated_at' => now(),
            ], $galleryIds));
        }
    }

    /** @return list<string> */
    private function ids(string $body, string $kind): array
    {
        $attribute = $kind === 'gallery' ? 'data-gallery-id' : 'data-media-id';
        preg_match_all('/'.preg_quote($attribute, '/').'=["\']([0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})["\']/i', $body, $matches);

        return array_values(array_unique(array_map('strtolower', $matches[1] ?? [])));
    }

    /** @return list<string> */
    private function urlIds(string $value): array
    {
        $path = filter_var($value, FILTER_VALIDATE_URL) ? (string) parse_url($value, PHP_URL_PATH) : $value;
        preg_match('~(?:\A|/)media/([0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})(?:/(?:optimized|thumbnail|original))?\z~i', $path, $matches);

        return isset($matches[1]) ? [strtolower($matches[1])] : [];
    }
}
