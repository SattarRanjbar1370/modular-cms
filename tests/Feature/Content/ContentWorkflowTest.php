<?php

namespace Tests\Feature\Content;

use App\Models\Agent;
use App\Models\ContentRevision;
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
        $this->get('/posts/public-article-v2')->assertOk()->assertSee('Hello');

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

    /** @return array{0: User, 1: string} */
    private function ownerToken(): array
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        return [$owner, app(ApiTokenService::class)->issue($owner, 'content-tests', ['*'])['plain_text_token']];
    }
}
