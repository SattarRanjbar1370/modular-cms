<?php

namespace Tests\Feature\Content;

use App\Models\Agent;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\ContentService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContentHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_scoped_token_limits_list_search_and_show_to_allowed_posts(): void
    {
        [$owner] = $this->ownerToken();
        $first = app(ContentService::class)->createPost($owner, ['title' => 'Allowed', 'body' => 'A']);
        $second = app(ContentService::class)->createPost($owner, ['title' => 'Hidden', 'body' => 'B']);
        $first = app(ContentService::class)->transitionPost($owner, $first, 'published', ['lock_version' => $first->lock_version]);
        app(ContentService::class)->transitionPost($owner, $second, 'published', ['lock_version' => $second->lock_version]);
        $issued = app(ApiTokenService::class)->issue($owner, 'scoped-content', ['posts.view'], null, [[
            'resource_type' => 'post',
            'resource_id' => (string) $first->getKey(),
            'permissions' => ['posts.view'],
        ]]);

        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/posts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->getKey());
        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/posts?q=Hidden')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/posts/'.$first->getKey())->assertOk();
        $this->requestWithToken($issued['plain_text_token'])->getJson('/api/v1/posts/'.$second->getKey())->assertForbidden();
    }

    public function test_slug_change_keeps_old_snapshot_url_until_publish_then_redirects_permanently(): void
    {
        [$owner, $token] = $this->ownerToken();
        $post = app(ContentService::class)->createPost($owner, [
            'title' => 'Canonical article',
            'slug' => 'canonical-old',
            'body' => '<p>Published body</p>',
            'canonical_url' => 'https://example.test/canonical-old',
        ]);
        $post = app(ContentService::class)->transitionPost($owner, $post, 'published', ['lock_version' => $post->lock_version]);
        $this->get('/posts/canonical-old')->assertOk()->assertSee('rel="canonical" href="https://example.test/canonical-old"', false);

        $post = app(ContentService::class)->updatePost($owner, $post, [
            'slug' => 'canonical-new',
            'body' => '<p>Unpublished body</p>',
            'lock_version' => $post->lock_version,
        ]);
        $this->get('/posts/canonical-old')->assertOk()->assertSee('Published body')->assertDontSee('Unpublished body');
        $this->get('/posts/canonical-new')->assertNotFound();

        $duplicate = app(ContentService::class)->createPost($owner, ['title' => 'Duplicate', 'slug' => 'canonical-old', 'body' => 'Duplicate']);
        try {
            app(ContentService::class)->transitionPost($owner, $duplicate, 'published', ['lock_version' => $duplicate->lock_version]);
            $this->fail('A duplicate published snapshot slug was accepted.');
        } catch (ValidationException) {
            $this->assertSame('draft', $duplicate->fresh()->status->value);
        }

        $post = app(ContentService::class)->transitionPost($owner, $post, 'published', ['lock_version' => $post->lock_version]);
        $this->get('/posts/canonical-new')->assertOk()->assertSee('Unpublished body');
        $this->get('/posts/canonical-old')->assertStatus(301)->assertHeader('Location', route('public.posts.show', ['slug' => 'canonical-new']));
        $this->assertNotNull($token);
    }

    public function test_transition_matrix_rejects_invalid_transitions_and_preserves_agent_direct_publish(): void
    {
        [$owner] = $this->ownerToken();
        $ownerToken = app(ApiTokenService::class)->issue($owner, 'workflow-owner', ['*'])['plain_text_token'];
        $post = app(ContentService::class)->createPost($owner, ['title' => 'Workflow', 'body' => 'Body']);

        $this->requestWithToken($ownerToken)->postJson('/api/v1/posts/'.$post->getKey().'/transition', [
            'status' => 'approved',
            'lock_version' => $post->lock_version,
        ])->assertForbidden();
        $pending = $this->requestWithToken($ownerToken)->postJson('/api/v1/posts/'.$post->getKey().'/transition', [
            'status' => 'pending_review',
            'lock_version' => $post->lock_version,
        ])->assertOk();
        $this->requestWithToken($ownerToken)->postJson('/api/v1/posts/'.$post->getKey().'/transition', [
            'status' => 'draft',
            'lock_version' => $pending->json('data.lock_version'),
        ])->assertOk();

        $agent = Agent::factory()->create(['responsible_user_id' => $owner->getKey()]);
        $agent->roles()->attach(Role::query()->where('slug', 'agent-content-publisher')->firstOrFail(), ['effect' => 'allow']);
        $agentToken = app(ApiTokenService::class)->issue($agent, 'publisher', [
            'posts.view', 'posts.view-drafts', 'posts.publish',
        ], null, null, $owner)['plain_text_token'];
        $draft = app(ContentService::class)->createPost($owner, ['title' => 'Agent published', 'body' => 'Agent body']);

        $this->requestWithToken($agentToken)->postJson('/api/v1/posts/'.$draft->getKey().'/transition', [
            'status' => 'published',
            'lock_version' => $draft->lock_version,
        ])->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_revision_counter_is_monotonic_after_repeated_updates(): void
    {
        [$owner] = $this->ownerToken();
        $service = app(ContentService::class);
        $post = $service->createPost($owner, ['title' => 'Revisioned', 'body' => 'v1']);
        $post = $service->updatePost($owner, $post, ['body' => 'v2', 'lock_version' => $post->lock_version]);
        $post = $service->updatePost($owner, $post, ['body' => 'v3', 'lock_version' => $post->lock_version]);

        $versions = $post->fresh()->revisions()->orderBy('version')->pluck('version')->all();
        $this->assertSame([1, 2, 3], $versions);
        $this->assertSame(3, (int) $post->fresh()->revision_version);
        $this->assertSame(3, $post->fresh()->revisions()->distinct('version')->count('version'));
    }

    /** @return array{0: User, 1: string} */
    private function ownerToken(): array
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        return [$owner, app(ApiTokenService::class)->issue($owner, 'content-hardening', ['*'])['plain_text_token']];
    }

    private function requestWithToken(string $token): self
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
