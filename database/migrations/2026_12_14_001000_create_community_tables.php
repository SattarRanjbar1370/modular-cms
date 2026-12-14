<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 30);
            $table->unsignedBigInteger('content_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('author_type', 30)->nullable();
            $table->unsignedBigInteger('author_id')->nullable();
            $table->string('guest_name', 150)->nullable();
            $table->string('guest_email', 255)->nullable();
            $table->text('body');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('report_count')->default(0);
            $table->timestamp('moderated_at')->nullable();
            $table->string('moderated_by_type', 30)->nullable();
            $table->unsignedBigInteger('moderated_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['content_type', 'content_id', 'status']);
            $table->index(['author_type', 'author_id']);
            $table->index(['status', 'created_at']);
            $table->foreign('parent_id')->references('id')->on('comments')->nullOnDelete();
        });

        Schema::create('comment_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('comment_id')->constrained('comments')->cascadeOnDelete();
            $table->string('reporter_type', 30)->nullable();
            $table->unsignedBigInteger('reporter_id')->nullable();
            $table->string('reason', 500);
            $table->string('source_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['reporter_type', 'reporter_id']);
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->string('sender_name', 150);
            $table->string('sender_email', 255);
            $table->string('subject', 255);
            $table->text('body');
            $table->string('status', 20)->default('unread');
            $table->string('assigned_type', 30)->nullable();
            $table->unsignedBigInteger('assigned_id')->nullable();
            $table->string('source_ip_hash', 64)->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['assigned_type', 'assigned_id']);
        });

        Schema::create('message_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('messages')->cascadeOnDelete();
            $table->string('author_type', 30);
            $table->unsignedBigInteger('author_id');
            $table->text('body');
            $table->string('delivery_status', 20)->default('internal');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['author_type', 'author_id']);
        });

        Schema::create('message_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('messages')->cascadeOnDelete();
            $table->string('actor_type', 30)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 50);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['actor_type', 'actor_id']);
            $table->index(['message_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_events');
        Schema::dropIfExists('message_replies');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('comment_reports');
        Schema::dropIfExists('comments');
    }
};
