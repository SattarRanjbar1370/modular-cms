<?php

namespace App\Http\Controllers\Media;

use App\Contracts\Core\AuditLogger;
use App\Contracts\Modules\MediaManager;
use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\Gallery;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GalleryController extends Controller
{
    public function __construct(private AuthorizationService $auth, private AuditLogger $audit) {}

    private function actor(Request $r): User|Agent
    {
        $a = $r->user('api') ?? $r->user('web') ?? $r->user();
        abort_unless($a instanceof User || $a instanceof Agent, 401);

        return $a;
    }

    private function allow(User|Agent $a, string $p, ?string $id = null): void
    {
        abort_unless($this->auth->allows($a, $p, null, $id ? 'gallery' : null, $id), 403);
    }

    private function payload(Gallery $g): array
    {
        return ['id' => $g->id, 'title' => $g->title, 'description' => $g->description, 'featured_media_id' => $g->featured_media_id, 'display_mode' => $g->display_mode, 'columns' => $g->columns, 'lightbox' => $g->lightbox, 'items' => $g->items->map(fn ($i) => ['media_id' => $i->media_id, 'position' => $i->position, 'title' => $i->title, 'description' => $i->description, 'alt_text' => $i->alt_text, 'media' => array_merge(app(MediaManager::class)->present($i->media), ['url' => $i->media->visibility === 'public' ? route('media.public', ['media' => $i->media_id]) : url('/admin/media/'.$i->media_id.'/file/optimized'), 'thumbnail_url' => $i->media->visibility === 'public' ? route('media.public', ['media' => $i->media_id, 'variant' => 'thumbnail']) : url('/admin/media/'.$i->media_id.'/file/thumbnail')])])->values()];
    }

    public function index(Request $r): JsonResponse
    {
        $a = $this->actor($r);
        $this->allow($a, 'gallery.view');
        $q = Gallery::with('items.media')->latest('updated_at');
        $scope = $this->auth->resourceScopeIds($a, 'gallery.view', 'gallery');
        if ($r->attributes->get('api_token') && $scope === []) {
            abort(403);
        }if ($scope !== null) {
            $q->whereIn('id', $scope);
        }if ($r->filled('q')) {
            $q->where('title', 'like', '%'.addcslashes((string) $r->query('q'), '%_').'%');
        }$p = $q->paginate(min(50, max(1, (int) $r->query('per_page', 20))));

        return response()->json(['data' => $p->getCollection()->map(fn ($g) => $this->payload($g)), 'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    public function store(Request $r): JsonResponse
    {
        $a = $this->actor($r);
        $this->allow($a, 'gallery.create');
        $d = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:5000', 'featured_media_id' => 'nullable|uuid', 'display_mode' => 'required|in:grid,slider', 'columns' => 'required|integer|min:1|max:8', 'lightbox' => 'required|boolean', 'items' => 'required|array|max:200', 'items.*.media_id' => 'required|uuid|distinct', 'items.*.title' => 'nullable|string|max:255', 'items.*.description' => 'nullable|string|max:2000', 'items.*.alt_text' => 'nullable|string|max:500']);

        return response()->json(['data' => DB::transaction(fn () => $this->saveGallery(new Gallery(['id' => (string) Str::uuid()]), $d, $a))], 201);
    }

    public function show(Request $r, string $gallery): JsonResponse
    {
        $a = $this->actor($r);
        $this->allow($a, 'gallery.view', $gallery);

        return response()->json(['data' => $this->payload(Gallery::with('items.media')->findOrFail($gallery))]);
    }

    public function update(Request $r, string $gallery): JsonResponse
    {
        $a = $this->actor($r);
        $this->allow($a, 'gallery.update', $gallery);
        $d = $r->validate(['title' => 'required|string|max:255', 'description' => 'nullable|string|max:5000', 'featured_media_id' => 'nullable|uuid', 'display_mode' => 'required|in:grid,slider', 'columns' => 'required|integer|min:1|max:8', 'lightbox' => 'required|boolean', 'items' => 'required|array|max:200', 'items.*.media_id' => 'required|uuid|distinct', 'items.*.title' => 'nullable|string|max:255', 'items.*.description' => 'nullable|string|max:2000', 'items.*.alt_text' => 'nullable|string|max:500']);

        return response()->json(['data' => DB::transaction(fn () => $this->saveGallery(Gallery::findOrFail($gallery), $d, $a))]);
    }

    public function duplicate(Request $r, string $gallery): JsonResponse
    {
        $a = $this->actor($r);
        $this->allow($a, 'gallery.create');
        $this->allow($a, 'gallery.view', $gallery);
        $g = Gallery::with('items')->findOrFail($gallery);
        $d = $g->only(['title', 'description', 'featured_media_id', 'display_mode', 'columns', 'lightbox']);
        $d['title'] = mb_substr($g->title.' (کپی)', 0, 255);
        $d['items'] = $g->items->map(fn ($i) => $i->only(['media_id', 'title', 'description', 'alt_text']))->all();

        return response()->json(['data' => DB::transaction(fn () => $this->saveGallery(new Gallery(['id' => (string) Str::uuid()]), $d, $a))], 201);
    }

    public function destroy(Request $r, string $gallery): JsonResponse
    {
        $a = $this->actor($r);
        $this->allow($a, 'gallery.delete', $gallery);
        if (DB::table('gallery_usages')->where('gallery_id', $gallery)->exists()) {
            return response()->json(['message' => 'این آلبوم به محتوای سایت ارجاع دارد.'], 409);
        }Gallery::findOrFail($gallery)->delete();
        $this->audit->record('gallery.deleted', $a, null, ['gallery_id' => $gallery]);

        return response()->json(['deleted' => true]);
    }

    private function saveGallery(Gallery $g, array $d, User|Agent $a): array
    {
        $ids = collect($d['items'])->pluck('media_id')->unique();
        $media = MediaAsset::whereIn('id', $ids)->get()->keyBy('id');
        abort_if($media->count() !== $ids->count(), 422, 'تصویر انتخاب‌شده وجود ندارد.');
        foreach ($media as $m) {
            abort_unless(str_starts_with($m->mime_type, 'image/'), 422, 'فقط فایل‌های تصویری می‌توانند در گالری قرار بگیرند.');
            abort_unless(app(MediaManager::class)->authorize($a, $m->id, 'view'), 403);
        }if (($d['featured_media_id'] ?? null)) {
            abort_unless($media->has($d['featured_media_id']), 422, 'تصویر شاخص باید از تصاویر آلبوم باشد.');
        }$g->fill(collect($d)->except('items')->all())->save();
        $g->items()->delete();
        foreach ($d['items'] as $n => $i) {
            $g->items()->create(['media_id' => $i['media_id'], 'position' => $n, 'title' => $i['title'] ?? null, 'description' => $i['description'] ?? null, 'alt_text' => $i['alt_text'] ?? null]);
        }$this->audit->record('gallery.saved', $a, $g, ['gallery_id' => $g->id, 'image_count' => count($d['items'])]);

        return $this->payload($g->load('items.media'));
    }
}
