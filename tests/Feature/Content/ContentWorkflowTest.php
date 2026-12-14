<?php

namespace Tests\Feature\Content;

use App\Models\Agent;
use App\Models\ContentRevision;
use App\Models\Gallery;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\ContentService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_post_crud_is_sanitized_idempotent_and_keeps_published_snapshot(): void
    {
        [$owner, $token] = $this->ownerToken();
        $payload = [
            'title' => 'Public article',
            'body' => '<p>Hello</p><script>alert(1)</script><img src="x" onerror="alert(2)">',
            'body_format' => 'html',
        ];

        $first = $this->withToken($token)->withHeader('Idempotency-Key', 'post-create-1')->postJson('/api/v1/posts', $payload);
        $first->assertCreated()->assertHeader('Idempotency-Replayed', 'false');
        $first->assertJsonPath('data.title', 'Public article');
        $this->assertStringNotContainsString('<script>', $first->getContent());
        $this->assertStringNotContainsString('onerror', $first->getContent());
        $postId = (int) $first->json('data.id');
        $lockVersion = (int) $first->json('data.lock_version');
        $slug = (string) $first->json('data.slug');

        $replayed = $this->withToken($token)->withHeader('Idempotency-Key', 'post-create-1')->postJson('/api/v1/posts', $payload);
        $replayed->assertCreated()->assertHeader('Idempotency-Replayed', 'true')->assertJsonPath('data.id', $postId);
        $this->assertSame(1, Post::query()->count());

        $published = $this->withToken($token)->postJson('/api/v1/posts/'.$postId.'/transition', [
            'status' => 'published',
            'lock_version' => $lockVersion,
        ]);
        $published->assertOk();
        $publishedVersion = (int) $published->json('data.lock_version');

        $this->get('/posts/'.$slug)->assertOk()->assertSee('Hello');

        $updated = $this->withToken($token)->putJson('/api/v1/posts/'.$postId, [
            'body' => '<p>Draft update</p>',
            'slug' => 'public article v2',
            'lock_version' => $publishedVersion,
        ]);
        $updated->assertOk()->assertJsonPath('data.status', 'pending_review');
        $this->get('/posts/'.$slug)->assertOk()->assertSee('Hello')->assertDontSee('Draft update');
        $this->get('/posts/public-article-v2')->assertNotFound();

        $this->withToken($token)->putJson('/api/v1/posts/'.$postId, [
            'body' => '<p>Stale update</p>',
            'lock_version' => $publishedVersion,
        ])->assertStatus(409);

        $this->assertDatabaseHas('audit_logs', ['action' => 'post.created', 'target_id' => (string) $postId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'post.status_changed', 'target_id' => (string) $postId]);
        $this->assertNotNull($owner->fresh());
    }

    public function test_agent_creator_cannot_publish_and_public_drafts_are_hidden(): void
    {
        [$owner, $ownerToken] = $this->ownerToken();
        $agent = Agent::factory()->create(['responsible_user_id' => $owner->getKey()]);
        $agent->roles()->attach(Role::query()->where('slug', 'agent-content-creator')->firstOrFail(), ['effect' => 'allow']);
        $agentToken = app(ApiTokenService::class)->issue($agent, 'content-creator', [
            'posts.view', 'posts.view-drafts', 'posts.create', 'posts.update-own', 'posts.submit-review',
        ], null, null, $owner);

        $created = $this->withToken($agentToken['plain_text_token'])->postJson('/api/v1/posts', [
            'title' => 'Agent draft',
            'body' => '<p>Private draft</p>',
        ])->assertCreated();
        $postId = (int) $created->json('data.id');
        $slug = (string) $created->json('data.slug');
        $lockVersion = (int) $created->json('data.lock_version');

        $this->get('/posts/'.$slug)->assertNotFound();
        $this->withToken($agentToken['plain_text_token'])->postJson('/api/v1/posts/'.$postId.'/transition', [
            'status' => 'published',
            'lock_version' => $lockVersion,
        ])->assertForbidden();

        $this->withToken($ownerToken)->postJson('/api/v1/posts/'.$postId.'/transition', [
            'status' => 'published',
            'lock_version' => $lockVersion,
        ])->assertOk();
        $this->get('/posts/'.$slug)->assertOk();
    }

    public function test_scheduled_content_is_published_once(): void
    {
        [$owner, $token] = $this->ownerToken();
        $created = app(ContentService::class)->createPost($owner, ['title' => 'Scheduled', 'body' => '<p>Later</p>']);
        $scheduled = app(ContentService::class)->transitionPost($owner, $created, 'scheduled', [
            'lock_version' => $created->lock_version,
            'scheduled_at' => now()->addHour()->toISOString(),
        ]);

        $scheduled->update(['scheduled_at' => Carbon::now()->subMinute()]);
        $this->assertSame(1, app(ContentService::class)->publishScheduled());
        $this->assertSame(0, app(ContentService::class)->publishScheduled());
        $this->assertSame('published', $scheduled->fresh()->status->value);
        $this->assertNotNull($scheduled->fresh()->published_snapshot);
        $this->assertNotNull($token);
    }

    public function test_pages_support_hierarchy_revisions_and_safe_restore(): void
    {
        [$owner, $token] = $this->ownerToken();
        $parent = app(ContentService::class)->createPage($owner, ['title' => 'Parent', 'body' => '<p>Parent body</p>']);
        $child = app(ContentService::class)->createPage($owner, ['title' => 'Child', 'body' => '<p>Child body</p>', 'parent_id' => $parent->getKey()]);

        $updated = $this->withToken($token)->putJson('/api/v1/pages/'.$child->getKey(), [
            'body' => '<p>Changed child</p>',
            'lock_version' => $child->lock_version,
        ])->assertOk();
        $currentVersion = (int) $updated->json('data.lock_version');
        $firstRevision = ContentRevision::query()
            ->where('revisionable_type', $child->getMorphClass())
            ->where('revisionable_id', $child->getKey())
            ->orderBy('version')
            ->firstOrFail();

        $restored = $this->withToken($token)->postJson('/api/v1/pages/'.$child->getKey().'/revisions/'.$firstRevision->getKey().'/restore', [
            'lock_version' => $currentVersion,
        ])->assertOk();
        $restored->assertJsonPath('data.body', '<p>Child body</p>');
        $this->assertSame(3, Page::query()->findOrFail($child->getKey())->revisions()->count());

        $this->expectException(ValidationException::class);
        app(ContentService::class)->updatePage($owner, $child->fresh(), ['parent_id' => $child->getKey(), 'lock_version' => $restored->json('data.lock_version')]);
    }

    public function test_tiptap_media_and_gallery_references_are_tracked_and_public_gallery_filters_private_images(): void
    {
        [$owner] = $this->ownerToken();
        $publicId = (string) Str::uuid();
        $privateId = (string) Str::uuid();
        foreach ([[$publicId, 'public'], [$privateId, 'private']] as [$id, $visibility]) {
            MediaAsset::query()->create([
                'id' => $id,
                'owner_type' => $owner->getMorphClass(),
                'owner_id' => $owner->getKey(),
                'checksum' => hash('sha256', $id),
                'original_name' => $id.'.jpg',
                'mime_type' => 'image/jpeg',
                'size' => 100,
                'optimized_size' => 90,
                'storage_path' => 'media/'.$id.'/optimized.jpg',
                'original_path' => 'media/'.$id.'/original.jpg',
                'thumbnail_path' => 'media/'.$id.'/thumbnail.jpg',
                'visibility' => $visibility,
            ]);
        }
        $gallery = Gallery::query()->create(['id' => (string) Str::uuid(), 'title' => 'گالری عمومی', 'display_mode' => 'grid', 'columns' => 2, 'lightbox' => true]);
        $gallery->items()->create(['media_id' => $publicId, 'position' => 0, 'alt_text' => 'تصویر عمومی']);
        $gallery->items()->create(['media_id' => $privateId, 'position' => 1, 'alt_text' => 'تصویر خصوصی']);
        $body = '<p>متن</p><img data-media-id="'.$publicId.'" src="/media/'.$publicId.'"><figure data-gallery-id="'.$gallery->id.'" data-gallery-display="grid">گالری</figure>';

        $post = app(ContentService::class)->createPost($owner, [
            'title' => 'محتوای رسانه‌ای',
            'slug' => 'media-content',
            'body' => $body,
            'featured_media_reference' => '/media/'.$privateId,
            'og_image_url' => 'https://example.test/media/'.$publicId,
        ]);
        $this->assertDatabaseHas('media_usages', ['media_id' => $publicId, 'resource_type' => 'posts', 'resource_id' => (string) $post->id, 'field' => 'body']);
        $this->assertDatabaseHas('media_usages', ['media_id' => $privateId, 'field' => 'body']);
        $this->assertDatabaseHas('media_usages', ['media_id' => $publicId, 'field' => 'revision:1']);
        $this->assertDatabaseHas('media_usages', ['media_id' => $privateId, 'field' => 'revision:1']);
        $this->assertDatabaseHas('gallery_usages', ['gallery_id' => $gallery->id, 'resource_type' => 'posts', 'resource_id' => (string) $post->id, 'field' => 'body']);
        $this->assertDatabaseHas('gallery_usages', ['gallery_id' => $gallery->id, 'field' => 'revision:1']);

        $published = app(ContentService::class)->transitionPost($owner, $post, 'published', ['lock_version' => $post->lock_version]);
        $this->assertDatabaseHas('gallery_usages', ['gallery_id' => $gallery->id, 'field' => 'published_body']);
        $this->assertDatabaseHas('media_usages', ['media_id' => $publicId, 'field' => 'published_body']);
        $this->get('/posts/media-content')->assertOk()
            ->assertSee('cms-gallery-grid', false)
            ->assertSee('/media/'.$publicId, false)
            ->assertDontSee('/media/'.$privateId, false);
        $this->assertNotNull($published->fresh()->published_snapshot);
        DB::table('gallery_usages')->where('gallery_id', $gallery->id)->delete();
    }

    /** @return array{0: User, 1: string} */
    private function ownerToken(): array
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        return [$owner, app(ApiTokenService::class)->issue($owner, 'content-tests', ['*'])['plain_text_token']];
    }
}
