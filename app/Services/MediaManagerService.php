<?php

namespace App\Services;

use App\Contracts\Modules\MediaManager;
use App\Models\Agent;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Filesystem;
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
        foreach (DB::table('gallery_items')->where('media_id', $mediaId)->get(['gallery_id']) as $row) {
            $usages[] = ['type' => 'galleries', 'id' => $row->gallery_id, 'field' => 'items'];
        }
        foreach (DB::table('galleries')->where('featured_media_id', $mediaId)->get(['id']) as $row) {
            $usages[] = ['type' => 'galleries', 'id' => $row->id, 'field' => 'featured_media_id'];
        }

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
            $this->assertImageFitsMemory((int) $image[0], (int) $image[1], (int) $file->getSize());
        }

        $checksum = hash_file('sha256', $file->getRealPath());
        $ownerType = $actor->getMorphClass();
        $inaccessibleOwnDuplicate = false;
        foreach (MediaAsset::query()->where('checksum', $checksum)->orderBy('id')->cursor() as $existing) {
            // A matching checksum is not evidence that the caller may discover or reuse a foreign asset.
            if ($this->authorize($actor, $existing->id, 'view')) {
                return [...$this->present($existing), 'duplicate' => true];
            }
            if ($existing->owner_type === $ownerType && (string) $existing->owner_id === (string) $actor->getKey()) {
                $inaccessibleOwnDuplicate = true;
            }
        }
        if ($inaccessibleOwnDuplicate) {
            throw new AuthorizationException;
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
        try {
            $this->putStream($disk, $originalPath, $file->getRealPath());
            $optimizedSize = null;
            if ($isImage && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $optimizedSize = $this->encodeImage($file->getRealPath(), $mime, $storagePath);
            } else {
                $this->putStream($disk, $storagePath, $file->getRealPath());
                if (! $isImage) {
                    $thumbnailPath = null;
                }
            }
            if ($isImage) {
                $this->createThumbnail($file->getRealPath(), $thumbnailPath);
            }
            $storedBytes = $disk->size($originalPath) + $disk->size($storagePath) + ($thumbnailPath ? $disk->size($thumbnailPath) : 0);
            $this->assertQuota($storedBytes);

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
                foreach (MediaAsset::query()->where('checksum', $checksum)->orderBy('id')->cursor() as $duplicate) {
                    if ($this->authorize($actor, $duplicate->id, 'view')) {
                        return [...$this->present($duplicate), 'duplicate' => true];
                    }
                }
                throw new MediaValidationException('The media could not be added to this library.', 0, $exception);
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
        $directory = DB::transaction(function () use ($mediaId, $actor): string {
            $asset = MediaAsset::query()->whereKey($mediaId)->lockForUpdate()->firstOrFail();
            if (! $this->authorize($actor, $mediaId, 'delete') || $this->usages($mediaId) !== []) {
                throw new MediaConflictException('Media in use or permission denied.');
            }
            $asset->delete();

            return 'media/'.$asset->id;
        });

        // Remove bytes only after the reference-checked row deletion commits; a cleanup failure leaves an orphan, not broken content.
        Storage::disk('local')->deleteDirectory($directory);
    }

    public function storageUsageBytes(?array $mediaIds = null): int
    {
        $query = DB::table('media_assets')->when($mediaIds !== null, fn ($builder) => $builder->whereIn('id', $mediaIds));
        $totals = (clone $query)->selectRaw('COALESCE(SUM(size), 0) as source_bytes, COALESCE(SUM(COALESCE(optimized_size, size)), 0) as optimized_bytes')->first();
        $baseBytes = (int) $totals->source_bytes + (int) $totals->optimized_bytes;
        $disk = Storage::disk('local');
        $thumbnailBytes = 0;
        foreach ((clone $query)->whereNotNull('thumbnail_path')->cursor(['thumbnail_path']) as $asset) {
            if ($disk->exists($asset->thumbnail_path)) {
                $thumbnailBytes += (int) $disk->size($asset->thumbnail_path);
            }
        }

        return $baseBytes + $thumbnailBytes;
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

    private function encodeImage(string $path, string $mime, string $target): int
    {
        $image = $this->decodeImage($path, $mime);
        if (! $image) {
            throw new MediaValidationException('The image could not be decoded safely.');
        }
        $temporary = tempnam(sys_get_temp_dir(), 'cms-media-');
        if ($temporary === false) {
            imagedestroy($image);
            throw new RuntimeException('The optimized image could not be generated.');
        }

        try {
            $written = match ($mime) {
                'image/jpeg' => imagejpeg($image, $temporary, 85),
                'image/png' => imagepng($image, $temporary, 7),
                'image/webp' => function_exists('imagewebp') ? imagewebp($image, $temporary, 82) : false,
            };
            if (! $written) {
                throw new MediaValidationException('The optimized image could not be generated on this host.');
            }
            $this->putStream(Storage::disk('local'), $target, $temporary);

            return (int) filesize($temporary);
        } finally {
            imagedestroy($image);
            @unlink($temporary);
        }
    }

    private function createThumbnail(string $path, ?string $target): void
    {
        if ($target === null) {
            return;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $source = $this->decodeImage($path, $mime);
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
        $temporary = tempnam(sys_get_temp_dir(), 'cms-thumb-');
        if ($temporary === false) {
            imagedestroy($source);
            imagedestroy($thumb);
            throw new RuntimeException('The media thumbnail could not be stored.');
        }
        try {
            if (! imagejpeg($thumb, $temporary, 82)) {
                throw new RuntimeException('The media thumbnail could not be generated.');
            }
            $this->putStream(Storage::disk('local'), $target, $temporary);
        } finally {
            imagedestroy($source);
            imagedestroy($thumb);
            @unlink($temporary);
        }
    }

    private function decodeImage(string $path, string $mime): \GdImage|false
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/gif' => @imagecreatefromgif($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
    }

    private function putStream(Filesystem $disk, string $target, string $sourcePath): void
    {
        $stream = @fopen($sourcePath, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The media file could not be read.');
        }
        try {
            if (! $disk->put($target, $stream)) {
                throw new RuntimeException('The media file could not be stored.');
            }
        } finally {
            fclose($stream);
        }
    }

    private function assertImageFitsMemory(int $width, int $height, int $sourceBytes): void
    {
        $limit = $this->memoryLimitBytes();
        if ($limit === null) {
            return;
        }
        $estimated = ($width * $height * 8) + ($sourceBytes * 2) + (16 * 1024 * 1024);
        if (memory_get_usage(true) + $estimated > $limit) {
            throw new MediaValidationException('The image exceeds the available memory budget for safe processing.');
        }
    }

    private function memoryLimitBytes(): ?int
    {
        $value = trim((string) ini_get('memory_limit'));
        if ($value === '' || $value === '-1') {
            return null;
        }
        if (preg_match('/\A(\d+)\s*([KMG]?)\z/i', $value, $matches) !== 1) {
            return null;
        }
        $factor = match (strtoupper($matches[2])) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };

        return (int) $matches[1] * $factor;
    }
}
