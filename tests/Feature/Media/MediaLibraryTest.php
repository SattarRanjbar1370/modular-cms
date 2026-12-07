<?php

namespace Tests\Feature\Media;

use App\Models\MediaAsset;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\OwnershipService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
}
