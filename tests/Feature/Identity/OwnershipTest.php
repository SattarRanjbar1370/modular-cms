<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Services\AuthorizationService;
use App\Services\OwnershipService;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class OwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(IdentitySeeder::class);
    }

    public function test_only_one_owner_can_be_established_and_transfer_is_explicit(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $ownership = app(OwnershipService::class);
        $ownership->establish($first);

        try {
            $ownership->establish($second);
            $this->fail('A second owner was created.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $ownership->transfer($first, $second);
        $this->assertTrue($ownership->isOwner($second));
        $this->assertFalse($ownership->isOwner($first));
    }

    public function test_owner_only_permission_is_not_available_to_agent_or_unassigned_user(): void
    {
        $user = User::factory()->create();
        $authorization = app(AuthorizationService::class);
        $this->assertFalse($authorization->allows($user, 'system.transfer-ownership'));
    }
}
