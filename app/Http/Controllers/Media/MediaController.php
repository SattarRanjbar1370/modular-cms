<?php

namespace App\Http\Controllers\Media;

use App\Contracts\Core\AuditLogger;
use App\Contracts\Modules\MediaManager;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\MediaConflictException;
use App\Services\MediaValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MediaController extends Controller
{
    public function __construct(private MediaManager $media, private AuthorizationService $authz, private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($this->authz->allowsForAccount($actor, 'media.view'), 403);
        $scope = $this->authz->resourceScopeIds($actor, 'media.view', 'media_asset');
        if ($request->attributes->get('api_token') && $scope === []) {
            abort(403);
        }

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:100'],
            'mime' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:image,document'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = MediaAsset::query()->latest('created_at');
        if ($scope !== null) {
            $query->whereIn('id', $scope);
        }
        if (! empty($data['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $data['q']).'%';
            $query->where(fn (Builder $builder) => $builder->where('original_name', 'like', $term)
                ->orWhere('title', 'like', $term)
                ->orWhere('alt_text', 'like', $term)
                ->orWhere('description', 'like', $term));
        }
        if (! empty($data['category'])) {
            $query->where('category', $data['category']);
        }
        if (! empty($data['mime'])) {
            $query->where('mime_type', $data['mime']);
        }
        if (($data['type'] ?? null) === 'image') {
            $query->where('mime_type', 'like', 'image/%');
        }
        if (($data['type'] ?? null) === 'document') {
            $query->where('mime_type', 'not like', 'image/%');
        }

        $page = $query->paginate((int) ($data['per_page'] ?? 24));
        $categories = MediaAsset::query()
            ->when($scope !== null, fn (Builder $builder) => $builder->whereIn('id', $scope))
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return response()->json([
            'data' => collect($page->items())->map(fn (MediaAsset $asset) => $this->media->present($asset))->values(),
            'categories' => $categories,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'storage' => [
                'used_bytes' => $this->media->storageUsageBytes($scope),
                'max_upload_bytes' => $this->media->maxUploadBytes(),
            ],
        ]);
    }

    public function upload(Request $r): JsonResponse
    {
        $a = $this->actor($r);
        $r->validate(['files' => ['required', 'array', 'min:1', 'max:20'], 'files.*' => ['required', 'file'], 'category' => ['nullable', 'string', 'max:100']]);
        $out = [];
        foreach ($r->file('files', []) as $f) {
            try {
                $m = $this->media->upload($f, $a, $r->input('category'));
                $out[] = ['success' => true, 'data' => $m];
                $this->audit->record('media.uploaded', $a, MediaAsset::find($m['id']), ['media_id' => $m['id'], 'duplicate' => $m['duplicate'] ?? false]);
            } catch (MediaValidationException|ValidationException $e) {
                $out[] = ['success' => false, 'name' => $f->getClientOriginalName(), 'message' => $e instanceof ValidationException ? 'فایل با محدودیت‌های رسانه سازگار نیست.' : $e->getMessage()];
            }
        }

        return response()->json(['results' => $out], collect($out)->every(fn ($x) => $x['success']) ? 201 : 207);
    }

    public function update(Request $r, string $media): JsonResponse
    {
        $a = $this->actor($r);
        $asset = MediaAsset::findOrFail($media);
        $this->allow($a, 'media.update', $media);
        $d = $r->validate(['title' => ['sometimes', 'nullable', 'string', 'max:255'], 'description' => ['sometimes', 'nullable', 'string', 'max:5000'], 'alt_text' => ['sometimes', 'nullable', 'string', 'max:500'], 'category' => ['sometimes', 'nullable', 'string', 'max:100'], 'visibility' => ['sometimes', 'in:public,private']]);
        $v = $this->media->update($media, $a, $d);
        $this->audit->record('media.updated', $a, $asset, ['media_id' => $media, 'fields' => array_keys($d)]);

        return response()->json(['data' => $v]);
    }

    public function destroy(Request $r, string $media): JsonResponse
    {
        $a = $this->actor($r);
        $this->allow($a, 'media.delete', $media);
        try {
            $this->media->delete($media, $a);
        } catch (MediaConflictException) {
            return response()->json(['message' => 'رسانه در حال استفاده است یا امکان حذف آن وجود ندارد.'], 409);
        }$this->audit->record('media.deleted', $a, null, ['media_id' => $media]);

        return response()->json(['deleted' => true]);
    }

    public function file(Request $r, string $media, string $variant = 'optimized')
    {
        $a = $this->actor($r);
        $asset = MediaAsset::findOrFail($media);
        if (! $this->media->authorize($a, $media, 'view')) {
            throw new AuthorizationException;
        }

        return $this->sendFile($asset, $variant, false);
    }

    public function publicFile(string $media, string $variant = 'optimized')
    {
        $asset = MediaAsset::findOrFail($media);
        abort_unless($asset->visibility === 'public', 404);

        return $this->sendFile($asset, $variant, true);
    }

    private function sendFile(MediaAsset $m, string $variant, bool $public)
    {
        abort_unless(in_array($variant, ['optimized', 'thumbnail', 'original'], true), 404);
        $p = match ($variant) {
            'original' => $m->original_path,'thumbnail' => $m->thumbnail_path,default => $m->storage_path
        };
        abort_unless(is_string($p) && preg_match('~\Amedia/'.preg_quote($m->id, '~').'/[a-z]+\.[a-z0-9]+\z~i', $p) === 1, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($p), 404);

        return response()->file($disk->path($p), ['Content-Type' => $variant === 'thumbnail' ? 'image/jpeg' : $m->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => $public ? 'public, max-age=86400' : 'private, no-store', 'Content-Disposition' => str_starts_with($m->mime_type, 'image/') && $variant !== 'original' ? 'inline' : 'attachment']);
    }

    private function actor(Request $r): User|Agent
    {
        $a = $r->user('api') ?? $r->user('web') ?? $r->user();
        abort_unless($a instanceof User || $a instanceof Agent, 401);

        return $a;
    }

    private function allow(User|Agent $a, string $p, ?string $id = null): void
    {
        abort_unless($this->authz->allows($a, $p, null, $id ? 'media_asset' : null, $id), 403);
    }
}
