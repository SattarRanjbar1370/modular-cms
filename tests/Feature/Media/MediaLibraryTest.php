<?php

namespace Tests\Feature\Media;

use App\Models\MediaAsset;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\MediaManagerService;
use App\Services\MediaValidationException;
use App\Services\OwnershipService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::factory()->create();
        app(OwnershipService::class)->establish($this->owner);
        Storage::fake('local');
    }

    public function test_owner_can_upload_list_search_and_update_media_without_losing_original(): void
    {
        $file = UploadedFile::fake()->image('cover.png', 32, 24);
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file], 'category' => 'news'])
            ->assertCreated()->assertJsonPath('results.0.success', true);
        $asset = MediaAsset::query()->firstOrFail();
        Storage::disk('local')->assertExists($asset->original_path);
        Storage::disk('local')->assertExists($asset->storage_path);
        Storage::disk('local')->assertExists($asset->thumbnail_path);
        $this->actingAs($this->owner)->getJson('/admin/media?q=cover&category=news')->assertOk()->assertJsonPath('meta.total', 1);
        $this->actingAs($this->owner)->putJson('/admin/media/'.$asset->id, ['title' => 'کاور خبر', 'alt_text' => 'تصویر فارسی', 'description' => 'شرح', 'category' => 'news'])->assertOk()->assertJsonPath('data.title', 'کاور خبر');
        $this->assertSame('تصویر فارسی', $asset->fresh()->alt_text);
    }

    public function test_duplicate_upload_is_deduplicated_per_owner(): void
    {
        $file = UploadedFile::fake()->image('same.png', 20, 20);
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file]])->assertCreated();
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file]])->assertCreated()->assertJsonPath('results.0.data.duplicate', true);
        $this->assertSame(1, MediaAsset::query()->count());
    }

    public function test_duplicate_detection_reuses_library_assets_only_when_the_actor_can_view_them(): void
    {
        $file = UploadedFile::fake()->image('shared.png', 20, 20);
        $foreignOwner = User::factory()->create();
        $foreign = $this->createAssetFor($foreignOwner, hash_file('sha256', $file->getRealPath()), 'media/shared/optimized.png');

        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file]])
            ->assertCreated()->assertJsonPath('results.0.data.id', $foreign->id)->assertJsonPath('results.0.data.duplicate', true);
        $this->assertSame(1, MediaAsset::query()->count());

        $anotherOwner = User::factory()->create();
        $restrictedFile = UploadedFile::fake()->image('restricted.png', 21, 20);
        $hidden = $this->createAssetFor($anotherOwner, hash_file('sha256', $restrictedFile->getRealPath()), 'media/hidden/optimized.png');
        $token = app(ApiTokenService::class)->issue($this->owner, 'create-only', ['media.create']);
        $this->withHeader('Authorization', 'Bearer '.$token['plain_text_token'])
            ->post('/api/v1/media/upload', ['files' => [$restrictedFile]])
            ->assertCreated()->assertJsonPath('results.0.data.duplicate', false)->assertJsonMissing(['id' => $hidden->id]);
        $this->assertSame(3, MediaAsset::query()->count());
    }

    public function test_storage_usage_uses_library_sizes_and_thumbnail_bytes(): void
    {
        $file = UploadedFile::fake()->image('usage.png', 24, 18);
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file]])->assertCreated();
        $asset = MediaAsset::query()->firstOrFail();
        $expected = $asset->size + ($asset->optimized_size ?? $asset->size) + Storage::disk('local')->size($asset->thumbnail_path);

        $this->assertSame($expected, app(MediaManagerService::class)->storageUsageBytes());
        $this->assertSame($expected, app(MediaManagerService::class)->storageUsageBytes([$asset->id]));
    }

    public function test_image_preflight_rejects_dimensions_that_exceed_the_php_memory_budget(): void
    {
        $previousLimit = ini_get('memory_limit');
        $this->assertNotFalse(ini_set('memory_limit', '256M'));
        $method = new \ReflectionMethod(MediaManagerService::class, 'assertImageFitsMemory');

        try {
            try {
                $method->invoke(app(MediaManagerService::class), 8192, 8192, 1024);
                $this->fail('The image should exceed the configured memory budget.');
            } catch (MediaValidationException) {
                $this->assertTrue(true);
            }
        } finally {
            if (is_string($previousLimit)) {
                ini_set('memory_limit', $previousLimit);
            }
        }
    }

    public function test_checksum_index_is_shared_by_the_migration_and_installer_sql(): void
    {
        $sql = file_get_contents(base_path('database/versions/0009_media_checksum_index.sql'));
        $versions = glob(base_path('database/versions/*.sql')) ?: [];
        sort($versions);
        $indexes = Schema::getIndexes('media_assets');

        $this->assertStringContainsString('media_checksum_index (checksum)', $sql);
        $this->assertCount(9, $versions);
        $this->assertSame('0009_media_checksum_index.sql', basename(end($versions)));
        $this->assertContains('media_checksum_index', array_column($indexes, 'name'));
        $this->assertSame(9, config('version.schema_sql_level'));
        $this->assertSame('0.9.0', config('version.schema'));
    }

    public function test_unapproved_mime_is_rejected_and_api_permissions_are_enforced(): void
    {
        $malicious = UploadedFile::fake()->createWithContent('payload.php', '<?php echo "no";');
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$malicious]])->assertStatus(207)->assertJsonPath('results.0.success', false);
        $token = app(ApiTokenService::class)->issue($this->owner, 'limited-media', ['system.view']);
        $this->withHeader('Authorization', 'Bearer '.$token['plain_text_token'])->getJson('/api/v1/media')->assertForbidden();
        $this->assertSame(0, MediaAsset::query()->count());
    }

    public function test_duplicate_public_route_is_blocked_for_private_media_and_references_prevent_deletion(): void
    {
        $file = UploadedFile::fake()->image('private.png', 20, 20);
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file]])->assertCreated();
        $asset = MediaAsset::query()->firstOrFail();
        $this->actingAs($this->owner)->putJson('/admin/media/'.$asset->id, ['visibility' => 'private'])->assertOk();
        $this->get('/media/'.$asset->id.'/thumbnail')->assertNotFound();
        $this->actingAs($this->owner)->get('/admin/media/'.$asset->id.'/file/thumbnail')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        DB::table('media_usages')->insert(['media_id' => $asset->id, 'resource_type' => 'post', 'resource_id' => '12', 'field' => 'body', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->deleteJson('/admin/media/'.$asset->id)->assertStatus(409);
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id]);
    }

    public function test_unreferenced_media_can_be_removed_with_its_private_files(): void
    {
        $file = UploadedFile::fake()->image('remove.png', 20, 20);
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file]])->assertCreated();
        $asset = MediaAsset::query()->firstOrFail();
        $this->actingAs($this->owner)->deleteJson('/admin/media/'.$asset->id)->assertOk();
        $this->assertDatabaseMissing('media_assets', ['id' => $asset->id]);
        Storage::disk('local')->assertMissing('media/'.$asset->id);
    }

    public function test_media_referenced_by_gallery_items_or_cover_cannot_be_deleted(): void
    {
        $file = UploadedFile::fake()->image('gallery-reference.png', 20, 20);
        $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [$file]])->assertCreated();
        $asset = MediaAsset::query()->firstOrFail();
        $galleryId = (string) Str::uuid();
        DB::table('galleries')->insert(['id' => $galleryId, 'title' => 'Referenced gallery', 'description' => null, 'featured_media_id' => null, 'display_mode' => 'grid', 'columns' => 3, 'lightbox' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('gallery_items')->insert(['gallery_id' => $galleryId, 'media_id' => $asset->id, 'position' => 0, 'title' => null, 'description' => null, 'alt_text' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->deleteJson('/admin/media/'.$asset->id)->assertStatus(409);

        DB::table('gallery_items')->where('media_id', $asset->id)->delete();
        DB::table('galleries')->where('id', $galleryId)->update(['featured_media_id' => $asset->id]);
        $this->actingAs($this->owner)->deleteJson('/admin/media/'.$asset->id)->assertStatus(409);
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id]);
    }

    public function test_scoped_api_token_only_lists_and_reads_media_inside_its_scope(): void
    {
        foreach (['first.png', 'second.png'] as $name) {
            $this->actingAs($this->owner)->post('/admin/media/upload', ['files' => [UploadedFile::fake()->image($name, $name === 'first.png' ? 20 : 21, 20)]])->assertCreated();
        }
        $assets = MediaAsset::query()->orderBy('original_name')->get();
        $allowed = $assets->firstWhere('original_name', 'first.png');
        $blocked = $assets->firstWhere('original_name', 'second.png');
        $issued = app(ApiTokenService::class)->issue($this->owner, 'scoped-media', ['media.view'], null, [[
            'resource_type' => 'media_asset',
            'resource_id' => $allowed->id,
            'permissions' => ['media.view'],
        ]]);

        $create = app(ApiTokenService::class)->issue($this->owner, 'scoped-media-create', ['media.create'], null, [[
            'resource_type' => 'media_asset',
            'resource_id' => null,
            'permissions' => ['media.create'],
        ]]);
        $this->withHeader('Authorization', 'Bearer '.$create['plain_text_token'])
            ->post('/api/v1/media/upload', ['files' => [UploadedFile::fake()->image('via-api.png', 23, 20)]])
            ->assertCreated();
        $this->withHeader('Authorization', 'Bearer '.$issued['plain_text_token'])
            ->getJson('/api/v1/media')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $allowed->id);
        $this->withHeader('Authorization', 'Bearer '.$issued['plain_text_token'])
            ->getJson('/api/v1/media/'.$blocked->id.'/file/optimized')->assertForbidden();
    }

    private function createAssetFor(User $owner, string $checksum, string $path): MediaAsset
    {
        $id = (string) Str::uuid();

        return MediaAsset::query()->create([
            'id' => $id,
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->id,
            'checksum' => $checksum,
            'original_name' => 'existing.png',
            'mime_type' => 'image/png',
            'size' => 100,
            'optimized_size' => 80,
            'width' => 10,
            'height' => 10,
            'storage_path' => $path,
            'original_path' => 'media/'.$id.'/original.png',
            'thumbnail_path' => null,
        ]);
    }
}
