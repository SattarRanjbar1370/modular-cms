<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use App\Services\AccessManagementService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
        $this->owner = User::factory()->create();
        app(OwnershipService::class)->establish($this->owner);
        $this->actingAs($this->owner);
    }

    public function test_content_and_taxonomy_can_be_managed_through_session_routes(): void
    {
        $category = $this->postJson('/admin/content/categories', ['name' => 'راهنما'])->assertCreated()->json('data');
        $tag = $this->postJson('/admin/content/tags', ['name' => 'Laravel'])->assertCreated()->json('data');
        $post = $this->postJson('/admin/content/posts', [
            'title' => 'مقاله آزمایشی',
            'body' => '<p>متن فارسی</p>',
            'category_ids' => [$category['id']],
            'tag_ids' => [$tag['id']],
        ])->assertCreated()->json('data');

        $this->getJson('/admin/content/posts?q=آزمایشی&per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $post['id'])
            ->assertJsonPath('meta.per_page', 1);
        $this->getJson('/admin/content/categories')
            ->assertOk()->assertJsonPath('data.0.posts_count', 1);
        $this->getJson('/admin/content/tags')
            ->assertOk()->assertJsonPath('data.0.posts_count', 1);

        $root = $this->postJson('/admin/content/pages', ['title' => 'صفحه والد', 'body' => 'متن'])->assertCreated()->json('data');
        $child = $this->postJson('/admin/content/pages', ['title' => 'صفحه فرزند', 'body' => 'متن', 'parent_id' => $root['id']])->assertCreated()->json('data');
        $this->assertSame($root['id'], $child['parent_id']);
    }

    public function test_content_workspace_includes_local_spa_controls_and_filters_taxonomy_tabs_by_permission(): void
    {
        $this->get('/admin?view=posts')->assertOk()
            ->assertSee('data-content-template', false)
            ->assertSee('data-content-sort', false)
            ->assertSee('data-content-category-filter', false)
            ->assertSee('data-content-preview-dialog', false)
            ->assertSee('data-content-editor-screen', false)
            ->assertSee('data-tiptap-root', false)
            ->assertSee('data-editor-tab="content"', false)
            ->assertSee('data-editor-tab="details"', false)
            ->assertSee('data-editor-tab="seo"', false)
            ->assertSee('data-editor-tab="history"', false)
            ->assertSee('data-editor-publish', false)
            ->assertSee('editor-overflow-menu', false)
            ->assertSee('toolbar-button-group', false)
            ->assertSee('aria-label="تاریخچه ویرایش"', false)
            ->assertSee('aria-label="قالب‌بندی متن"', false)
            ->assertSee('data-editor-command="ordered-list"', false)
            ->assertSee('data-editor-command="align-right"', false)
            ->assertSee('aria-label="افزودن پیوند"', false)
            ->assertSee('admin-assets/tiptap-editor.js', false)
            ->assertSee('data-content-kind="categories"', false);

        $viewer = User::factory()->create();
        app(AccessManagementService::class)->assignRole($this->owner, $viewer, Role::query()->where('slug', 'viewer')->firstOrFail());
        $this->actingAs($viewer)->get('/admin?view=posts')->assertOk()
            ->assertSee('data-content-kind="categories"', false)
            ->assertDontSee('data-content-kind="tags"', false);
    }

    public function test_content_history_duplicate_bulk_trash_restore_and_permanent_delete(): void
    {
        $post = $this->postJson('/admin/content/posts', ['title' => 'چرخه محتوا', 'body' => 'نسخه اول'])->assertCreated()->json('data');
        $post = $this->putJson('/admin/content/posts/'.$post['id'], [
            'body' => 'نسخه دوم',
            'lock_version' => $post['lock_version'],
        ])->assertOk()->json('data');
        $this->getJson('/admin/content/posts/'.$post['id'].'/revisions')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/admin/content/posts/'.$post['id'].'/duplicate')->assertCreated()->assertJsonPath('data.status', 'draft');

        $this->postJson('/admin/content/posts/bulk', ['action' => 'trash', 'ids' => [$post['id']]])
            ->assertOk()->assertJsonPath('affected', 1);
        $this->getJson('/admin/content/posts?trashed=1')->assertOk()->assertJsonPath('data.0.id', $post['id']);
        $this->postJson('/admin/content/posts/'.$post['id'].'/restore')->assertOk();
        $this->deleteJson('/admin/content/posts/'.$post['id'].'/force')->assertOk();
        $this->assertDatabaseMissing('posts', ['id' => $post['id']]);
    }

    public function test_deleting_a_category_detaches_it_without_deleting_related_posts(): void
    {
        $category = $this->postJson('/admin/content/categories', ['name' => 'حذف امن'])->assertCreated()->json('data');
        $post = $this->postJson('/admin/content/posts', [
            'title' => 'محتوای پایدار', 'body' => 'متن', 'category_ids' => [$category['id']],
        ])->assertCreated()->json('data');

        $this->deleteJson('/admin/content/categories/'.$category['id'])->assertOk();

        $this->assertDatabaseHas('posts', ['id' => $post['id'], 'title' => 'محتوای پایدار']);
        $this->assertDatabaseHas('categories', ['id' => $category['id']]);
        $this->assertDatabaseMissing('category_post', ['post_id' => $post['id'], 'category_id' => $category['id']]);
    }

    public function test_user_without_content_permission_cannot_open_content_routes(): void
    {
        $viewer = User::factory()->create();
        app(AccessManagementService::class)->assignRole($this->owner, $viewer, Role::query()->where('slug', 'viewer')->firstOrFail());

        $this->actingAs($viewer)->getJson('/admin/content/posts')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($viewer)->postJson('/admin/content/posts', ['title' => 'No access', 'body' => 'No access'])->assertForbidden();
    }
}
