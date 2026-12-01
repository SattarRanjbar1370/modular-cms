<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $columns = [
            'dependencies' => static function (Blueprint $table): void {
                $table->json('dependencies')->nullable();
            },
            'minimum_core_version' => static function (Blueprint $table): void {
                $table->string('minimum_core_version', 50)->nullable();
            },
            'permissions' => static function (Blueprint $table): void {
                $table->json('permissions')->nullable();
            },
            'settings' => static function (Blueprint $table): void {
                $table->json('settings')->nullable();
            },
            'services' => static function (Blueprint $table): void {
                $table->json('services')->nullable();
            },
            'events' => static function (Blueprint $table): void {
                $table->json('events')->nullable();
            },
            'health_status' => static function (Blueprint $table): void {
                $table->string('health_status', 20)->default('unknown');
            },
            'health_details' => static function (Blueprint $table): void {
                $table->json('health_details')->nullable();
            },
        ];

        foreach ($columns as $name => $definition) {
            if (! Schema::hasColumn('modules', $name)) {
                Schema::table('modules', $definition);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $columns = ['health_details', 'health_status', 'events', 'services', 'settings', 'permissions', 'minimum_core_version', 'dependencies'];
        foreach ($columns as $column) {
            if (Schema::hasColumn('modules', $column)) {
                Schema::table('modules', static function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
