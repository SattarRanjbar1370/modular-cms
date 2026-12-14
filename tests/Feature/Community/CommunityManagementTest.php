<?php

namespace Tests\Feature\Community;

use App\Enums\ContentStatus;
use App\Models\Post;
use App\Models\User;
use App\Services\OwnershipService;
use App\Services\SettingsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CommunityManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::factory()->create();
        app(OwnershipService::class)->establish($this->owner);
        $this->post = Post::query()->create([
            'title' => 'مقاله دیدگاه', 'slug' => 'comment-post', 'body' => '<p>متن</p>', 'body_format' => 'html',
            'author_type' => $this->owner->getMorphClass(), 'author_id' => $this->owner->getKey(),
            'status' => ContentStatus::Published, 'published_at' => now(), 'comments_enabled' => true,
        ]);
        $this->actingAs($this->owner);
    }

    public function test_guest_comment_is_plain_text_pending_and_can_be_moderated(): void
    {
        $created = $this->postJson('/comments', [
            'content_type' => 'post', 'content_id' => $this->post->getKey(), 'guest_name' => 'مهمان',
            'guest_email' => 'guest@example.test', 'body' => '<script>alert(1)</script><b>متن فارسی</b>',
        ])->assertCreated()->json('comment');

        $this->assertDatabaseHas('comments', ['id' => $created['id'], 'status' => 'pending', 'body' => 'alert(1)متن فارسی']);
        $this->getJson('/admin/comments?status=pending')->assertOk()->assertJsonPath('data.0.id', (int) $created['id']);
        $this->postJson('/admin/comments/'.$created['id'].'/moderate', ['decision' => 'approved'])->assertOk();
        $this->assertDatabaseHas('comments', ['id' => $created['id'], 'status' => 'approved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'comment.moderated']);
    }

    public function test_comment_permission_and_content_setting_are_enforced(): void
    {
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->getJson('/admin/comments')->assertForbidden();
        $this->actingAs($this->owner)->postJson('/comments', ['content_type' => 'page', 'content_id' => '999999', 'guest_name' => 'x', 'guest_email' => 'x@example.test', 'body' => 'متن'])->assertUnprocessable();
    }

    public function test_contact_message_is_received_and_internal_reply_is_recorded_without_email_delivery(): void
    {
        $message = $this->postJson('/contact', ['name' => 'فرستنده', 'email' => 'sender@example.test', 'subject' => 'پرسش', 'message' => '<b>سلام</b>'])->assertCreated()->json('message');
        $this->assertDatabaseHas('messages', ['id' => $message['id'], 'status' => 'unread', 'body' => 'سلام']);
        $this->getJson('/admin/messages')->assertOk()->assertJsonPath('data.0.id', (int) $message['id']);
        $this->postJson('/admin/messages/'.$message['id'].'/reply', ['body' => 'پاسخ داخلی'])->assertOk()->assertJsonPath('reply.delivery_status', 'internal');
        $this->assertDatabaseHas('messages', ['id' => $message['id'], 'status' => 'replied']);
        $this->assertDatabaseHas('message_replies', ['message_id' => $message['id'], 'delivery_status' => 'internal']);
    }

    public function test_system_and_settings_workspace_use_existing_core_services(): void
    {
        $this->getJson('/admin/settings')->assertOk()->assertJsonStructure(['settings']);
        $this->getJson('/admin/system/summary')->assertOk()->assertJsonStructure(['version', 'health', 'updater']);
        $this->getJson('/admin/system')->assertOk()->assertJsonStructure(['version', 'health', 'modules', 'updater']);
        $this->getJson('/admin/system/updater')->assertOk()->assertJsonStructure(['updater', 'permissions']);
        $this->putJson('/admin/settings/site.title', ['value' => 'سایت آزمایشی'])->assertOk()->assertJsonPath('setting.value', 'سایت آزمایشی');
        $this->assertSame('سایت آزمایشی', app(SettingsService::class)->getPublic('site.title'));
    }
}
