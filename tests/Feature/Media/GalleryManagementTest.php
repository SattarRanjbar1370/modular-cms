<?php

namespace Tests\Feature\Media;

use App\Models\Gallery;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\OwnershipService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GalleryManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private array $images;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::factory()->create();
        app(OwnershipService::class)->establish($this->owner);
        $this->images = [];
        foreach (['one', 'two', 'three'] as $name) {
            $id = (string) Str::uuid();
            $this->images[] = $id;
            MediaAsset::query()->create(['id' => $id, 'owner_type' => $this->owner->getMorphClass(), 'owner_id' => $this->owner->id, 'checksum' => hash('sha256', $name), 'original_name' => "$name.jpg", 'mime_type' => 'image/jpeg', 'size' => 100, 'optimized_size' => 90, 'width' => 10, 'height' => 10, 'storage_path' => "media/$id/optimized.jpg", 'original_path' => "media/$id/original.jpg", 'thumbnail_path' => "media/$id/thumbnail.jpg"]);
        }
    }

    private function payload(): array
    {
        return ['title' => 'آلبوم آزمایشی', 'description' => 'شرح', 'display_mode' => 'grid', 'columns' => 3, 'lightbox' => true, 'featured_media_id' => $this->images[0], 'items' => array_map(fn ($id) => ['media_id' => $id, 'title' => 'عنوان', 'description' => 'توضیح', 'alt_text' => 'جایگزین'], array_slice($this->images, 0, 2))];
    }

    public function test_owner_can_create_reorder_edit_and_duplicate_gallery_without_copying_media(): void
    {
        $this->actingAs($this->owner)->postJson('/admin/galleries', $this->payload())->assertCreated()->assertJsonPath('data.items.1.position', 1);
        $gallery = Gallery::firstOrFail();
        $d = $this->payload();
        $d['items'] = array_reverse($d['items']);
        $d['title'] = 'ویرایش';
        $this->actingAs($this->owner)->putJson('/admin/galleries/'.$gallery->id, $d)->assertOk()->assertJsonPath('data.items.0.media_id', $this->images[1]);
        $this->actingAs($this->owner)->postJson('/admin/galleries/'.$gallery->id.'/duplicate')->assertCreated();
        $this->assertSame(2, Gallery::count());
        $this->assertSame(3, MediaAsset::count());
    }

    public function test_referenced_gallery_cannot_be_deleted_and_unreferenced_gallery_can(): void
    {
        $this->actingAs($this->owner)->postJson('/admin/galleries', $this->payload())->assertCreated();
        $g = Gallery::firstOrFail();
        DB::table('gallery_usages')->insert(['gallery_id' => $g->id, 'resource_type' => 'posts', 'resource_id' => '1', 'field' => 'body', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->deleteJson('/admin/galleries/'.$g->id)->assertStatus(409);
        DB::table('gallery_usages')->delete();
        $this->actingAs($this->owner)->deleteJson('/admin/galleries/'.$g->id)->assertOk();
    }

    public function test_gallery_api_requires_permission_and_rejects_missing_media(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/admin/galleries')->assertForbidden();
        $d = $this->payload();
        $d['items'][0]['media_id'] = (string) Str::uuid();
        $this->actingAs($this->owner)->postJson('/admin/galleries', $d)->assertStatus(422);

        $documentId = (string) Str::uuid();
        MediaAsset::query()->create(['id' => $documentId, 'owner_type' => $this->owner->getMorphClass(), 'owner_id' => $this->owner->id, 'checksum' => hash('sha256', $documentId), 'original_name' => 'document.pdf', 'mime_type' => 'application/pdf', 'size' => 100, 'storage_path' => "media/$documentId/document.pdf", 'original_path' => "media/$documentId/document.pdf"]);
        $d['items'][0]['media_id'] = $documentId;
        $this->actingAs($this->owner)->postJson('/admin/galleries', $d)->assertStatus(422);
    }
}
