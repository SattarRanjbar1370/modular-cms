<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 190)->unique();
            $table->text('description')->nullable();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['parent_id', 'deleted_at']);
        });

        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 190)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['posts', 'pages'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName): void {
                $table->id();
                $table->string('title', 255);
                $table->string('slug', 190)->unique();
                if ($tableName === 'posts') {
                    $table->text('excerpt')->nullable();
                }
                $table->longText('body');
                $table->string('body_format', 20)->default('html');
                $table->string('author_type', 100);
                $table->unsignedBigInteger('author_id');
                $table->string('status', 30)->default('draft');
                $table->json('published_snapshot')->nullable();
                $table->string('featured_media_reference', 255)->nullable();
                $table->string('meta_title', 255)->nullable();
                $table->text('meta_description')->nullable();
                $table->string('canonical_url', 2048)->nullable();
                if ($tableName === 'posts') {
                    $table->boolean('comments_enabled')->default(true);
                    $table->boolean('is_featured')->default(false);
                } else {
                    $table->boolean('is_homepage')->default(false);
                    $table->boolean('show_in_navigation')->default(true);
                    $table->unsignedInteger('sort_order')->default(0);
                    $table->foreignId('parent_id')->nullable()->constrained('pages')->nullOnDelete();
                }
                $table->timestamp('published_at')->nullable();
                $table->timestamp('scheduled_at')->nullable();
                $table->unsignedInteger('lock_version')->default(1);
                $table->timestamps();
                $table->softDeletes();
                $table->index(['status', 'published_at', 'scheduled_at']);
                $table->index(['author_type', 'author_id']);
            });
        }

        Schema::create('category_post', function (Blueprint $table): void {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->primary(['post_id', 'category_id']);
        });

        Schema::create('post_tag', function (Blueprint $table): void {
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['post_id', 'tag_id']);
        });

        Schema::create('content_revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('revisionable_type', 100);
            $table->unsignedBigInteger('revisionable_id');
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->text('change_summary')->nullable();
            $table->string('editor_type', 100);
            $table->unsignedBigInteger('editor_id');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['revisionable_type', 'revisionable_id', 'version'], 'content_rev_version_unique');
            $table->index(['revisionable_type', 'revisionable_id']);
            $table->index(['editor_type', 'editor_id']);
        });

        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100);
            $table->string('actor_type', 100);
            $table->unsignedBigInteger('actor_id');
            $table->string('operation', 120);
            $table->char('request_hash', 64);
            $table->json('response_body');
            $table->unsignedSmallInteger('status_code')->default(200);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['key', 'actor_type', 'actor_id', 'operation'], 'idempotency_actor_operation_unique');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('content_revisions');
        Schema::dropIfExists('post_tag');
        Schema::dropIfExists('category_post');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('categories');
    }
};
