<?php

namespace App\Services;

use App\Contracts\Modules\MediaManager;
use App\Models\Agent;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MediaManagerService implements MediaManager
{
    public function __construct(private readonly AuthorizationService $authorization) {}

    /** @param array<string, mixed> $metadata */
    public function register(string $mediaId, User|Agent $owner, array $metadata): array
    {
        return $this->present(MediaAsset::query()->create([
            'id' => $mediaId,
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
            ...array_intersect_key($metadata, array_flip(['checksum', 'original_name', 'mime_type', 'size', 'optimized_size', 'width', 'height', 'storage_path', 'original_path', 'thumbnail_path', 'title', 'description', 'alt_text', 'category', 'visibility'])),
        ]));
    }

    public function find(string $mediaId): ?array
    {
        $asset = MediaAsset::query()->find($mediaId);

        return $asset ? $this->present($asset) : null;
    }

    /** @param array<string, mixed> $metadata */
    public function update(string $mediaId, User|Agent $actor, array $metadata): array
    {
        $asset = MediaAsset::query()->findOrFail($mediaId);
        $this->assertAuthorized($actor, $mediaId, 'update');
        $metadata = array_intersect_key($metadata, array_flip(['title', 'description', 'alt_text', 'category', 'visibility']));
        if (isset($metadata['visibility']) && ! in_array($metadata['visibility'], ['public', 'private'], true)) {
            throw new MediaValidationException('Invalid media visibility.');
        }
        $asset->fill($metadata)->save();

        return $this->present($asset->fresh());
    }

    public function authorize(User|Agent $actor, string $mediaId, string $action): bool
    {
        if (! in_array($action, ['view', 'update', 'delete', 'create'], true)) {
            return false;
        }

        return $this->authorization->allows($actor, 'media.'.$action, null, 'media_asset', $mediaId);
    }

    public function usages(string $mediaId): array
    {
        $asset = MediaAsset::query()->findOrFail($mediaId);
        $usages = DB::table('media_usages')->where('media_id', $mediaId)
            ->get(['resource_type', 'resource_id', 'field'])
            ->map(fn (object $row): array => ['type' => $row->resource_type, 'id' => $row->resource_id, 'field' => $row->field])
            ->all();

        foreach ([Post::class => 'posts', Page::class => 'pages'] as $model => $type) {
            $query = $model::query()->where(function ($query) use ($asset, $mediaId): void {
                $query->whereIn('featured_media_reference', [$mediaId, $asset->storage_path, $asset->original_path, route('media.public', ['media' => $mediaId]), route('media.public', ['media' => $mediaId, 'variant' => 'thumbnail'])])
                    ->orWhereJsonContains('published_snapshot->featured_media_reference', $mediaId)
                    ->orWhereJsonContains('published_snapshot->featured_media_reference', $asset->storage_path);
            });
            foreach ($query->get(['id']) as $content) {
                $usages[] = ['type' => $type, 'id' => $content->getKey(), 'field' => 'featured_media_reference'];
            }
        }

        return $usages;
    }

    public function canDelete(User|Agent $actor, string $mediaId): bool
    {
        return $this->authorize($actor, $mediaId, 'delete') && $this->usages($mediaId) === [];
    }

    /** @return array<string, mixed> */
    public function upload(UploadedFile $file, User|Agent $actor, ?string $category = null): array
    {
        $token = app()->bound('request') ? request()->attributes->get('api_token') : null;
        if (! $this->authorization->allows($actor, 'media.create', $token, 'media_asset', '*')) {
            throw new AuthorizationException;
        }
        $maxBytes = $this->maxUploadBytes();
        if ($file->getSize() > $maxBytes) {
            throw new MediaValidationException('The uploaded file exceeds the configured per-file limit.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        if (! in_array($mime, config('media.allowed_mimes', []), true)) {
            throw new MediaValidationException('This file type is not allowed.');
        }
        $isImage = str_starts_with($mime, 'image/');
        $image = null;
        if ($isImage) {
            if (! extension_loaded('gd')) {
                throw new MediaValidationException('Image processing requires the GD extension on this host.');
            }
            $image = @getimagesize($file->getRealPath());
            if (! is_array($image) || ($image['mime'] ?? null) !== $mime || ((int) $image[0] * (int) $image[1]) > 40000000) {
                throw new MediaValidationException('The image data is invalid or exceeds the supported dimensions.');
            }
        }

        $checksum = hash_file('sha256', $file->getRealPath());
        $ownerType = $actor->getMorphClass();
        $existing = MediaAsset::query()->where('owner_type', $ownerType)->where('owner_id', $actor->getKey())->where('checksum', $checksum)->first();
        if ($existing) {
            return [...$this->present($existing), 'duplicate' => true];
        }
        $this->assertQuota((int) $file->getSize());

        $id = (string) Str::uuid();
        $base = 'media/'.$id;
        $extension = $this->extensionForMime($mime);
        $originalPath = $base.'/original.'.$extension;
        $storagePath = $base.'/optimized.'.$extension;
        $thumbnailPath = $isImage ? $base.'/thumbnail.jpg' : null;
        $disk = Storage::disk('local');
        $disk->makeDirectory($base);
        if (! $disk->put($originalPath, file_get_contents($file->getRealPath()))) {
            throw new RuntimeException('The media file could not be stored.');
        }

        try {
            $optimizedSize = null;
            if ($isImage && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $optimized = $this->encodeImage($file->getRealPath(), $mime);
                if (! $disk->put($storagePath, $optimized)) {
                    throw new RuntimeException('The optimized media file could not be stored.');
                }
                $optimizedSize = strlen($optimized);
            } else {
                if (! $disk->put($storagePath, file_get_contents($file->getRealPath()))) {
                    throw new RuntimeException('The media file could not be stored.');
                }
                if (! $isImage) {
                    $thumbnailPath = null;
                }
            }
            if ($isImage) {
                $this->createThumbnail($file->getRealPath(), $thumbnailPath);
            }
            $storedBytes = $disk->size($originalPath) + $disk->size($storagePath) + ($thumbnailPath ? $disk->size($thumbnailPath) : 0);
            $this->assertQuota(0);

            try {
                $asset = MediaAsset::query()->create([
                    'id' => $id,
                    'owner_type' => $ownerType,
                    'owner_id' => $actor->getKey(),
                    'checksum' => $checksum,
                    'original_name' => $this->safeOriginalName($file->getClientOriginalName()),
                    'mime_type' => $mime,
                    'size' => (int) $file->getSize(),
                    'optimized_size' => $optimizedSize,
                    'width' => $image[0] ?? null,
                    'height' => $image[1] ?? null,
                    'storage_path' => $storagePath,
                    'original_path' => $originalPath,
                    'thumbnail_path' => $thumbnailPath,
                    'category' => $category,
                ]);
            } catch (QueryException $exception) {
                $disk->deleteDirectory($base);
                $duplicate = MediaAsset::query()->where('owner_type', $ownerType)->where('owner_id', $actor->getKey())->where('checksum', $checksum)->first();
                if ($duplicate) {
                    return [...$this->present($duplicate), 'duplicate' => true];
                }
                throw $exception;
            }
        } catch (Throwable $exception) {
            $disk->deleteDirectory($base);
            throw $exception;
        }

        return [...$this->present($asset), 'duplicate' => false];
    }

    /** @return array<string, mixed> */
    public function present(MediaAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'original_name' => $asset->original_name,
            'mime_type' => $asset->mime_type,
            'size' => $asset->size,
            'optimized_size' => $asset->optimized_size,
            'width' => $asset->width,
            'height' => $asset->height,
            'title' => $asset->title,
            'description' => $asset->description,
            'alt_text' => $asset->alt_text,
            'category' => $asset->category,
            'visibility' => $asset->visibility,
            'checksum' => $asset->checksum,
            'created_at' => $asset->created_at?->toIso8601String(),
            'url' => $asset->visibility === 'public' ? route('media.public', ['media' => $asset->id]) : null,
            'thumbnail_url' => $asset->visibility === 'public' && $asset->thumbnail_path ? route('media.public', ['media' => $asset->id, 'variant' => 'thumbnail']) : null,
        ];
    }

    public function delete(string $mediaId, User|Agent $actor): void
    {
        if (! $this->canDelete($actor, $mediaId)) {
            throw new MediaConflictException('Media in use or permission denied.');
        }
        $asset = MediaAsset::query()->findOrFail($mediaId);
        Storage::disk('local')->deleteDirectory('media/'.$asset->id);
        $asset->delete();
    }

    public function storageUsageBytes(?array $mediaIds = null): int
    {
        if ($mediaIds === null) {
            $paths = Storage::disk('local')->allFiles('media');
        } else {
            $paths = MediaAsset::query()->whereIn('id', $mediaIds)->get(['storage_path', 'original_path', 'thumbnail_path'])
                ->flatMap(fn (MediaAsset $asset) => array_filter([$asset->storage_path, $asset->original_path, $asset->thumbnail_path]))->all();
        }

        return array_sum(array_map(static fn (string $path): int => (int) (filesize(Storage::disk('local')->path($path)) ?: 0), $paths));
    }

    public function maxUploadBytes(): int
    {
        $value = app(SettingsService::class)->get('media.max_upload_mb', config('media.max_upload_mb', 20));

        return max(1, min(100, (int) $value)) * 1024 * 1024;
    }

    private function assertAuthorized(User|Agent $actor, string $mediaId, string $action): void
    {
        if (! $this->authorize($actor, $mediaId, $action)) {
            throw new AuthorizationException;
        }
    }

    private function assertQuota(int $newBytes): void
    {
        $quota = (int) app(SettingsService::class)->get('media.storage_quota_mb', config('media.storage_quota_mb', 2048)) * 1024 * 1024;
        if ($this->storageUsageBytes() + $newBytes > $quota) {
            throw new MediaValidationException('The media storage quota would be exceeded.');
        }
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => throw new MediaValidationException('Unsupported media type.'),
        };
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return mb_substr($name !== '' ? $name : 'file', 0, 255);
    }

    private function encodeImage(string $path, string $mime): string
    {
        $image = @imagecreatefromstring((string) file_get_contents($path));
        if (! $image) {
            throw new MediaValidationException('The image could not be decoded safely.');
        }
        if ($mime === 'image/webp' && ! function_exists('imagewebp')) {
            imagedestroy($image);
            throw new MediaValidationException('WebP processing is unavailable on this host.');
        }
        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png' => imagepng($image, null, 7),
            'image/webp' => imagewebp($image, null, 82),
        };
        $output = ob_get_clean();
        imagedestroy($image);
        if (! is_string($output) || $output === '') {
            throw new RuntimeException('The optimized image could not be generated.');
        }

        return $output;
    }

    private function createThumbnail(string $path, ?string $target): void
    {
        if ($target === null) {
            return;
        }
        $source = @imagecreatefromstring((string) file_get_contents($path));
        if (! $source) {
            throw new MediaValidationException('The image could not be decoded safely.');
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, (int) config('media.thumbnail_edge', 480) / max($width, $height));
        $thumb = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        $background = imagecolorallocate($thumb, 255, 255, 255);
        imagefill($thumb, 0, 0, $background);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, imagesx($thumb), imagesy($thumb), $width, $height);
        ob_start();
        imagejpeg($thumb, null, 82);
        $output = ob_get_clean();
        imagedestroy($source);
        imagedestroy($thumb);
        if (! is_string($output) || ! Storage::disk('local')->put($target, $output)) {
            throw new RuntimeException('The media thumbnail could not be stored.');
        }
    }
}
