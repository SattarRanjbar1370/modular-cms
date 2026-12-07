<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('owner_type', 30);
            $table->unsignedBigInteger('owner_id');
            $table->string('checksum', 64);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->unsignedBigInteger('optimized_size')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('storage_path', 500);
            $table->string('original_path', 500);
            $table->string('thumbnail_path', 500)->nullable();
            $table->string('title', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('alt_text', 500)->nullable();
            $table->string('category', 100)->nullable();
            $table->string('visibility', 10)->default('public');
            $table->timestamps();
            $table->unique(['owner_type', 'owner_id', 'checksum'], 'media_owner_checksum_unique');
            $table->index(['category', 'created_at'], 'media_category_created_index');
            $table->index(['mime_type', 'created_at'], 'media_mime_created_index');
        });

        Schema::create('media_usages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('media_id');
            $table->string('resource_type', 50);
            $table->string('resource_id', 100);
            $table->string('field', 100);
            $table->timestamps();
            $table->unique(['media_id', 'resource_type', 'resource_id', 'field'], 'media_usage_resource_unique');
            $table->foreign('media_id')->references('id')->on('media_assets')->cascadeOnDelete();
            $table->index(['resource_type', 'resource_id'], 'media_usage_resource_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_usages');
        Schema::dropIfExists('media_assets');
    }
};
