<?php

namespace Tests\Feature\Content;

use App\Models\Agent;
use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\OwnershipService;
use Database\Seeders\CoreSettingsSeeder;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
        $this->seed(CoreSettingsSeeder::class);
    }

    public function test_published_seo_metadata_open_graph_jsonld_sitemap_and_robots_are_served(): void
    {
        [$owner, $token] = $this->ownerToken();
        $this->withToken($token)->putJson('/api/v1/settings/site.url', ['value' => 'https://seo.example.test'])
            ->assertOk();
        $this->withToken($token)->putJson('/api/v1/settings/seo.title_suffix', ['value' => 'نمونه سایت'])
            ->assertOk();
        $this->withToken($token)->putJson('/api/v1/settings/seo.robots_txt', ['value' => "User-agent: *\nDisallow: /private"])
            ->assertOk();

        $created = $this->withToken($token)->postJson('/api/v1/posts', [
            'title' => 'مقاله عمومی',
            'slug' => 'public-seo',
            'body' => '<p>متن فارسی</p>',
            'meta_title' => '<script>alert(1)</script>',
            'meta_description' => 'توضیح امن',
            'canonical_url' => 'https://seo.example.test/posts/public-seo',
            'meta_robots' => 'index,follow',
            'og_title' => 'عنوان اشتراک‌گذاری',
            'og_description' => 'توضیح اشتراک‌گذاری',
            'og_image_url' => 'https://seo.example.test/media/share.png',
        ])->assertCreated();

        $published = $this->withToken($token)->postJson('/api/v1/posts/'.$created->json('data.id').'/transition', [
            'status' => 'published',
            'lock_version' => $created->json('data.lock_version'),
        ])->assertOk();

        $this->get('/posts/public-seo')->assertOk()
            ->assertSee('<meta name="robots" content="index,follow">', false)
            ->assertSee('property="og:title" content="عنوان اشتراک‌گذاری"', false)
            ->assertSee('property="og:image" content="https://seo.example.test/media/share.png"', false)
            ->assertSee('rel="canonical" href="https://seo.example.test/posts/public-seo"', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('Article', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertStringContainsString('Disallow: /private', $robots->getContent());
        $this->assertStringContainsString('Sitemap: https://seo.example.test/sitemap.xml', $robots->getContent());

        $sitemap = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString('https://seo.example.test/posts/public-seo', $sitemap);

        $noindex = $this->withToken($token)->postJson('/api/v1/posts', [
            'title' => 'مطلب خصوصی برای موتور جست‌وجو',
            'slug' => 'motor-search-private',
            'body' => '<p>محتوا</p>',
            'meta_robots' => 'noindex,nofollow',
        ])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/posts/'.$noindex->json('data.id').'/transition', [
            'status' => 'published',
            'lock_version' => $noindex->json('data.lock_version'),
        ])->assertOk();

        $sitemap = $this->get('/sitemap.xml')->streamedContent();
        $this->assertStringNotContainsString('motor-search-private', $sitemap);

        $page = $this->withToken($token)->postJson('/api/v1/pages', [
            'title' => 'درباره ما',
            'slug' => 'public-about',
            'body' => '<p>معرفی سایت</p>',
            'meta_description' => 'صفحه عمومی درباره ما',
        ])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/pages/'.$page->json('data.id').'/transition', [
            'status' => 'published',
            'lock_version' => $page->json('data.lock_version'),
        ])->assertOk();
        $this->get('/pages/public-about')->assertOk()
            ->assertSee('صفحه عمومی درباره ما', false)
            ->assertSee('"@type":"WebPage"', false)
            ->assertSee('"dateModified":', false);
        $sitemap = $this->get('/sitemap.xml')->streamedContent();
        $this->assertStringContainsString('https://seo.example.test/pages/public-about', $sitemap);
        $this->withToken($token)->putJson('/api/v1/settings/site.active', ['value' => false])->assertOk();
        $inactiveRobots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('Disallow: /', $inactiveRobots);
        $this->assertStringNotContainsString('Disallow: /private', $inactiveRobots);
        $this->assertSame('published', $published->json('data.status'));
        $this->assertTrue($owner->isAccessActive());
    }

    public function test_published_slug_changes_redirect_directly_to_latest_slug_without_loops(): void
    {
        [, $token] = $this->ownerToken();
        $created = $this->withToken($token)->postJson('/api/v1/posts', ['title' => 'نسخه اول', 'slug' => 'old-address', 'body' => '<p>نسخه منتشرشده</p>'])->assertCreated();
        $published = $this->withToken($token)->postJson('/api/v1/posts/'.$created->json('data.id').'/transition', [
            'status' => 'published', 'lock_version' => $created->json('data.lock_version'),
        ])->assertOk();

        $renamed = $this->withToken($token)->putJson('/api/v1/posts/'.$created->json('data.id'), [
            'slug' => 'new-address', 'lock_version' => $published->json('data.lock_version'),
        ])->assertOk();
        $publishedAgain = $this->withToken($token)->postJson('/api/v1/posts/'.$created->json('data.id').'/transition', [
            'status' => 'published', 'lock_version' => $renamed->json('data.lock_version'),
        ])->assertOk();

        $this->get('/posts/old-address')->assertStatus(301)->assertHeader('Location', route('public.posts.show', ['slug' => 'new-address']));
        $renamedAgain = $this->withToken($token)->putJson('/api/v1/posts/'.$created->json('data.id'), [
            'slug' => 'final-address', 'lock_version' => $publishedAgain->json('data.lock_version'),
        ])->assertOk();
        $this->withToken($token)->postJson('/api/v1/posts/'.$created->json('data.id').'/transition', [
            'status' => 'published', 'lock_version' => $renamedAgain->json('data.lock_version'),
        ])->assertOk();

        $this->get('/posts/old-address')->assertStatus(301)->assertHeader('Location', route('public.posts.show', ['slug' => 'final-address']));
        $this->get('/posts/new-address')->assertStatus(301)->assertHeader('Location', route('public.posts.show', ['slug' => 'final-address']));
        $this->get('/posts/final-address')->assertOk()->assertSee('نسخه منتشرشده');
    }

    public function test_taxonomy_seo_fields_require_the_dedicated_permission(): void
    {
        [$owner, $ownerToken] = $this->ownerToken();
        $category = $this->withToken($ownerToken)->postJson('/api/v1/categories', [
            'name' => 'راهنما',
            'meta_title' => 'راهنمای سایت',
            'meta_description' => 'توضیح دسته‌بندی',
        ])->assertCreated()->assertJsonPath('data.meta_title', 'راهنمای سایت');

        $agent = Agent::factory()->create(['responsible_user_id' => $owner->getKey()]);
        $agent->roles()->attach(Role::query()->where('slug', 'agent-content-manager')->firstOrFail(), ['effect' => 'allow']);
        $agentToken = app(ApiTokenService::class)->issue($agent, 'taxonomy-seo-test', ['categories.view', 'categories.update'], null, null, $owner)['plain_text_token'];

        $this->withToken($agentToken)->putJson('/api/v1/categories/'.$category->json('data.id'), [
            'meta_title' => 'تغییر غیرمجاز',
        ])->assertForbidden();
    }

    public function test_published_modified_time_tracks_only_the_public_snapshot(): void
    {
        [, $token] = $this->ownerToken();
        $this->travelTo(now()->startOfDay());
        $created = $this->withToken($token)->postJson('/api/v1/posts', [
            'title' => 'زمان انتشار',
            'slug' => 'modified-date',
            'body' => '<table><tbody><tr><td dir="rtl" style="color: #14d6c3; text-align: right">متن</td></tr></tbody></table>',
        ])->assertCreated();
        $published = $this->withToken($token)->postJson('/api/v1/posts/'.$created->json('data.id').'/transition', [
            'status' => 'published',
            'lock_version' => $created->json('data.lock_version'),
        ])->assertOk();
        $firstModified = Post::query()->findOrFail($created->json('data.id'))->published_snapshot['modified_at'];

        $this->assertIsString($firstModified);
        $this->get('/posts/modified-date')->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('color: #14d6c3', false)
            ->assertSee('<table>', false)
            ->assertSee('"dateModified":"'.$firstModified.'"', false);
        $this->assertStringContainsString('<lastmod>'.Carbon::parse($firstModified)->toAtomString().'</lastmod>', $this->get('/sitemap.xml')->streamedContent());

        $this->travel(1)->days();
        $updated = $this->withToken($token)->putJson('/api/v1/posts/'.$created->json('data.id'), [
            'body' => '<p>Draft only</p>',
            'lock_version' => $published->json('data.lock_version'),
        ])->assertOk();
        $this->assertSame('pending_review', $updated->json('data.status'));
        $this->get('/posts/modified-date')->assertOk()->assertSee('"dateModified":"'.$firstModified.'"', false)->assertDontSee('Draft only');
        $this->assertStringContainsString('<lastmod>'.Carbon::parse($firstModified)->toAtomString().'</lastmod>', $this->get('/sitemap.xml')->streamedContent());

        $republished = $this->withToken($token)->postJson('/api/v1/posts/'.$created->json('data.id').'/transition', [
            'status' => 'published',
            'lock_version' => $updated->json('data.lock_version'),
        ])->assertOk();
        $republishedModified = Post::query()->findOrFail($created->json('data.id'))->published_snapshot['modified_at'];
        $this->assertNotSame($firstModified, $republishedModified);
        $this->get('/posts/modified-date')->assertOk()->assertSee('"dateModified":"'.$republishedModified.'"', false)->assertSee('Draft only');
        $this->assertStringContainsString('<lastmod>'.Carbon::parse($republishedModified)->toAtomString().'</lastmod>', $this->get('/sitemap.xml')->streamedContent());

        $this->travelBack();
    }

    /** @return array{User, string} */
    private function ownerToken(): array
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $token = app(ApiTokenService::class)->issue($owner, 'seo-tests', ['*'])['plain_text_token'];

        return [$owner, $token];
    }
}
