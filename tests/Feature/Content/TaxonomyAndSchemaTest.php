<?php

namespace Tests\Feature\Content;

use App\Models\Post;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Services\ContentService;
use App\Services\OwnershipService;
use App\Support\ContentSchema;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TaxonomyAndSchemaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_content_tables_and_columns_match_the_schema_contract(): void
    {
        foreach (ContentSchema::tables() as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table));
            $this->assertTrue(Schema::hasColumns($table, $columns));
        }
    }

    public function test_seo_sql_contract_contains_additive_fields_and_redirect_index(): void
    {
        $sql = file_get_contents(base_path('database/versions/0006_seo_and_slug_redirects.sql'));

        $this->assertIsString($sql);
        foreach (['`meta_robots`', '`og_title`', '`og_description`', '`og_image_url`', '`content_slug_redirects`', '`content_slug_redirect_type_old_unique`'] as $contract) {
            $this->assertStringContainsString($contract, $sql);
        }
        $this->assertStringNotContainsString('DROP TABLE', strtoupper($sql));
        $this->assertSame(10, config('version.schema_sql_level'));
    }

    public function test_versioned_sql_is_independent_and_rerunning_migrations_preserves_content(): void
    {
        $sql = file_get_contents(base_path('database/versions/0003_content_management.sql'));
        $hardeningSql = file_get_contents(base_path('database/versions/0004_content_hardening.sql'));
        $identitySql = file_get_contents(base_path('database/versions/0001_identity_and_access.sql'));
        $coreSql = file_get_contents(base_path('database/versions/0002_core_settings_and_modules.sql'));

        $this->assertIsString($sql);
        $this->assertIsString($hardeningSql);
        $this->assertIsString($identitySql);
        $this->assertIsString($coreSql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `posts`', $sql);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `content_revisions`', $sql);
        $this->assertStringContainsString('revision_version', $hardeningSql);
        $this->assertStringNotContainsString('CREATE TABLE IF NOT EXISTS `posts`', $identitySql);
        $this->assertStringNotContainsString('CREATE TABLE IF NOT EXISTS `posts`', $coreSql);

        [$owner] = $this->ownerToken();
        $post = app(ContentService::class)->createPost($owner, ['title' => 'Preserved', 'body' => 'Keep']);
        Artisan::call('migrate', ['--force' => true]);
        $this->assertDatabaseHas('posts', ['id' => $post->getKey(), 'title' => 'Preserved']);
    }

    public function test_taxonomy_is_attached_and_detached_without_deleting_the_post(): void
    {
        [$owner, $token] = $this->ownerToken();
        $category = $this->withToken($token)->postJson('/api/v1/categories', ['name' => 'News'])->assertCreated()->json('data');
        $tag = $this->withToken($token)->postJson('/api/v1/tags', ['name' => 'Featured'])->assertCreated()->json('data');
        $post = $this->withToken($token)->postJson('/api/v1/posts', [
            'title' => 'Taxonomy',
            'body' => 'Body',
            'category_ids' => [$category['id']],
            'tag_ids' => [$tag['id']],
        ])->assertCreated();

        $postId = (int) $post->json('data.id');
        $this->withToken($token)->deleteJson('/api/v1/categories/'.$category['id'])->assertOk();
        $this->assertDatabaseHas('posts', ['id' => $postId]);
        $this->assertDatabaseMissing('category_post', ['post_id' => $postId, 'category_id' => $category['id']]);
        $this->assertInstanceOf(Post::class, Post::find($postId));
        $this->assertNotNull($owner->fresh());
    }

    /** @return array{0: User, 1: string} */
    private function ownerToken(): array
    {
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);

        return [$owner, app(ApiTokenService::class)->issue($owner, 'content-tests', ['*'])['plain_text_token']];
    }
}
