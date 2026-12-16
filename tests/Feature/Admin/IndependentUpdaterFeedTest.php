<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndependentUpdaterFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_independent_operation_changes_are_visible_only_as_a_revision(): void
    {
        $this->seed(IdentitySeeder::class);
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        $directory = storage_path('framework/testing/feed-'.bin2hex(random_bytes(6)));
        mkdir($directory, 0700, true);
        config(['updater.operations_path' => $directory]);
        $file = $directory.'/operation.json';
        try {
            $initial = $this->actingAs($owner)->getJson('/admin/changes')->assertOk()->json('updater_revision');
            file_put_contents($file, json_encode(['operation_id' => str_repeat('a', 32), 'status' => 'applying', 'backup_path' => 'private-test-path']));
            $created = $this->getJson('/admin/changes')->assertOk()->assertDontSee('private-test-path')->json('updater_revision');
            $this->assertNotSame($initial, $created);
            file_put_contents($file, json_encode(['operation_id' => str_repeat('a', 32), 'status' => 'completed']));
            $changed = $this->getJson('/admin/changes')->assertOk()->json('updater_revision');
            $this->assertNotSame($created, $changed);
            $this->assertSame($changed, $this->getJson('/admin/changes')->json('updater_revision'));
            unlink($file);
            $this->assertSame($initial, $this->getJson('/admin/changes')->json('updater_revision'));
            $viewer = User::factory()->create();
            $this->actingAs($viewer)->getJson('/admin/changes')->assertForbidden();
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            rmdir($directory);
        }
    }

    public function test_public_operation_directory_is_rejected(): void
    {
        $this->seed(IdentitySeeder::class);
        $owner = User::factory()->create();
        app(OwnershipService::class)->establish($owner);
        config(['updater.operations_path' => public_path()]);
        $this->actingAs($owner)->getJson('/admin/changes')->assertOk()->assertJsonPath('updater_revision', null);
    }
}
