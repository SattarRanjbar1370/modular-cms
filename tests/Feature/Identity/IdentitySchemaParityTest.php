<?php

namespace Tests\Feature\Identity;

use App\Support\IdentitySchema;
use Database\Seeders\IdentitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IdentitySchemaParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrations_and_versioned_sql_share_identity_contract(): void
    {
        $this->seed(IdentitySeeder::class);
        $sql = file_get_contents(base_path('database/versions/0001_identity_and_access.sql'));
        $quote = chr(96);

        foreach (IdentitySchema::tables() as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), 'Missing table: '.$table);
            $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS '.$quote.$table.$quote, $sql);
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), 'Missing column '.$table.'.'.$column);
                $this->assertStringContainsString($quote.$column.$quote, $sql);
            }
        }
    }
}
