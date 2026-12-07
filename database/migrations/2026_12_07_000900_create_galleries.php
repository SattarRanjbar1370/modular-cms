<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('galleries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->uuid('featured_media_id')->nullable();
            $table->string('display_mode', 12)->default('grid');
            $table->unsignedTinyInteger('columns')->default(3);
            $table->boolean('lightbox')->default(true);
            $table->timestamps();
            $table->foreign('featured_media_id')->references('id')->on('media_assets')->nullOnDelete();
            $table->index('updated_at');
        });
        Schema::create('gallery_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('gallery_id');
            $table->uuid('media_id');
            $table->unsignedInteger('position')->default(0);
            $table->string('title', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('alt_text', 500)->nullable();
            $table->timestamps();
            $table->unique(['gallery_id', 'media_id']);
            $table->unique(['gallery_id', 'position']);
            $table->foreign('gallery_id')->references('id')->on('galleries')->cascadeOnDelete();
            $table->foreign('media_id')->references('id')->on('media_assets')->restrictOnDelete();
        });
        Schema::create('gallery_usages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('gallery_id');
            $table->string('resource_type', 40);
            $table->string('resource_id', 100);
            $table->string('field', 80);
            $table->timestamps();
            $table->unique(['gallery_id', 'resource_type', 'resource_id', 'field']);
            $table->foreign('gallery_id')->references('id')->on('galleries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_usages');
        Schema::dropIfExists('gallery_items');
        Schema::dropIfExists('galleries');
    }
};
