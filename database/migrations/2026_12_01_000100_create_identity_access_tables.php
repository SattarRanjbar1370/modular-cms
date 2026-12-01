<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('subject_type', 20)->default('human');
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_owner_role')->default(false);
            $table->timestamps();
            $table->index(['subject_type', 'is_system']);
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('domain', 50);
            $table->string('action', 50);
            $table->text('description')->nullable();
            $table->boolean('is_owner_only')->default(false);
            $table->boolean('is_future')->default(false);
            $table->timestamps();
            $table->index(['domain', 'action']);
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->string('effect', 10)->default('allow');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->primary(['role_id', 'permission_id']);
            $table->index(['effect', 'starts_at', 'ends_at']);
        });

        Schema::create('agents', function (Blueprint $table): void {
            $table->id();
            $table->string('identifier')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('provider')->nullable();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active');
            $table->timestamp('access_expires_at')->nullable();
            $table->unsignedInteger('rate_limit_per_minute')->default(60);
            $table->unsignedInteger('operation_limit')->nullable();
            $table->unsignedInteger('operation_window_seconds')->nullable();
            $table->json('allowed_ips')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'access_expires_at']);
        });

        Schema::create('role_user', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->string('effect', 10)->default('allow');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->primary(['user_id', 'role_id']);
            $table->index(['effect', 'starts_at', 'ends_at']);
        });

        Schema::create('role_agent', function (Blueprint $table): void {
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->string('effect', 10)->default('allow');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->primary(['agent_id', 'role_id']);
            $table->index(['effect', 'starts_at', 'ends_at']);
        });

        foreach (['user_permissions' => 'user_id', 'agent_permissions' => 'agent_id'] as $tableName => $subjectColumn) {
            Schema::create($tableName, function (Blueprint $table) use ($subjectColumn): void {
                $table->foreignId($subjectColumn)->constrained($subjectColumn === 'user_id' ? 'users' : 'agents')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
                $table->string('effect', 10)->default('allow');
                $table->json('scope_json')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();
                $table->unique([$subjectColumn, 'permission_id']);
                $table->index(['effect', 'starts_at', 'ends_at']);
            });
        }

        Schema::create('site_owners', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE site_owners ADD CONSTRAINT site_owners_id_singleton CHECK (id = 1)');
        }
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER site_owners_singleton_insert BEFORE INSERT ON site_owners WHEN NEW.id <> 1 BEGIN SELECT RAISE(ABORT, 'site_owners accepts only id 1'); END");
            DB::statement("CREATE TRIGGER site_owners_singleton_update BEFORE UPDATE OF id ON site_owners WHEN NEW.id <> 1 BEGIN SELECT RAISE(ABORT, 'site_owners accepts only id 1'); END");
        }

        Schema::create('api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('tokenable_type', 30);
            $table->unsignedBigInteger('tokenable_id');
            $table->string('name');
            $table->char('token_hash', 64)->unique();
            $table->json('abilities');
            $table->json('resource_scopes')->nullable();
            $table->unsignedInteger('rate_limit_per_minute')->nullable();
            $table->unsignedInteger('operation_limit')->nullable();
            $table->unsignedInteger('operation_window_seconds')->nullable();
            $table->json('allowed_ips')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tokenable_type', 'tokenable_id']);
            $table->index(['revoked_at', 'expires_at']);
        });

        Schema::create('access_scopes', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('api_token_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('resource_type', 100);
            $table->string('resource_id')->nullable();
            $table->json('actions');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['resource_type', 'resource_id']);
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::create('two_factor_authentications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('secret');
            $table->text('recovery_codes');
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('security_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('actor_type', 30)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('event', 100);
            $table->string('subject_type', 100)->nullable();
            $table->string('subject_id')->nullable();
            $table->uuid('request_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->boolean('success')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['actor_type', 'actor_id']);
            $table->index(['event', 'created_at']);
            $table->index(['request_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('actor_type', 30)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 100);
            $table->string('target_type', 100)->nullable();
            $table->string('target_id')->nullable();
            $table->uuid('request_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['actor_type', 'actor_id']);
            $table->index(['target_type', 'target_id']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            DB::statement('DROP TRIGGER IF EXISTS site_owners_singleton_insert');
            DB::statement('DROP TRIGGER IF EXISTS site_owners_singleton_update');
        }
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('two_factor_authentications');
        Schema::dropIfExists('access_scopes');
        Schema::dropIfExists('api_tokens');
        Schema::dropIfExists('site_owners');
        Schema::dropIfExists('agent_permissions');
        Schema::dropIfExists('user_permissions');
        Schema::dropIfExists('role_agent');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('agents');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
