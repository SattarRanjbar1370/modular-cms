<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table): void {
                $table->id();
                $table->string('namespace', 100);
                $table->string('key', 190);
                $table->string('type', 30);
                $table->longText('value')->nullable();
                $table->longText('default_value')->nullable();
                $table->json('validation_rules')->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_public')->default(true);
                $table->boolean('is_sensitive')->default(false);
                $table->boolean('is_protected')->default(false);
                $table->timestamps();
                $table->unique(['namespace', 'key']);
                $table->index(['namespace', 'is_public']);
            });
        }

        if (! Schema::hasTable('setting_changes')) {
            Schema::create('setting_changes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('setting_id')->nullable()->constrained('settings')->nullOnDelete();
                $table->string('namespace', 100);
                $table->string('key', 190);
                $table->string('actor_type', 30)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->string('action', 50);
                $table->char('old_value_hash', 64)->nullable();
                $table->char('new_value_hash', 64)->nullable();
                $table->boolean('old_value_present')->default(false);
                $table->boolean('new_value_present')->default(false);
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['namespace', 'key', 'created_at']);
                $table->index(['actor_type', 'actor_id']);
            });
        }

        if (! Schema::hasTable('modules')) {
            Schema::create('modules', function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 100)->unique();
                $table->string('name', 150);
                $table->string('version', 50);
                $table->text('description')->nullable();
                $table->string('service_provider')->nullable();
                $table->string('status', 20)->default('enabled');
                $table->json('config')->nullable();
                $table->json('dependencies')->nullable();
                $table->string('minimum_core_version', 50)->nullable();
                $table->json('permissions')->nullable();
                $table->json('settings')->nullable();
                $table->json('services')->nullable();
                $table->json('events')->nullable();
                $table->string('health_status', 20)->default('unknown');
                $table->json('health_details')->nullable();
                $table->boolean('is_core')->default(false);
                $table->timestamp('installed_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'is_core']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setting_changes');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('modules');
    }
};
