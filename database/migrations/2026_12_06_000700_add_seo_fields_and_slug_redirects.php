<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'pages', 'categories', 'tags'] as $tableName) {
            foreach ([
                'meta_title' => fn (Blueprint $table) => $table->string('meta_title', 255)->nullable(),
                'meta_description' => fn (Blueprint $table) => $table->text('meta_description')->nullable(),
                'canonical_url' => fn (Blueprint $table) => $table->string('canonical_url', 2048)->nullable(),
                'meta_robots' => fn (Blueprint $table) => $table->string('meta_robots', 24)->nullable(),
                'og_title' => fn (Blueprint $table) => $table->string('og_title', 255)->nullable(),
                'og_description' => fn (Blueprint $table) => $table->text('og_description')->nullable(),
                'og_image_url' => fn (Blueprint $table) => $table->string('og_image_url', 2048)->nullable(),
            ] as $column => $addColumn) {
                if (! Schema::hasColumn($tableName, $column)) {
                    Schema::table($tableName, fn (Blueprint $table) => $addColumn($table));
                }
            }
        }

        if (! Schema::hasTable('content_slug_redirects')) {
            Schema::create('content_slug_redirects', function (Blueprint $table): void {
                $table->id();
                $table->string('content_type', 16);
                $table->unsignedBigInteger('content_id');
                $table->string('old_slug', 190);
                $table->string('target_slug', 190);
                $table->timestamps();
                $table->unique(['content_type', 'old_slug'], 'content_slug_redirect_type_old_unique');
                $table->index(['content_type', 'content_id'], 'content_slug_redirect_content_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_slug_redirects');
        foreach (['tags', 'categories', 'pages', 'posts'] as $tableName) {
            foreach (['og_image_url', 'og_description', 'og_title', 'meta_robots', 'canonical_url', 'meta_description', 'meta_title'] as $column) {
                if (Schema::hasColumn($tableName, $column)) {
                    Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
    }
};
