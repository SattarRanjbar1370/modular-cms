<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('status', 20)->default('active')->after('password');
            $table->timestamp('access_expires_at')->nullable()->after('status');
            $table->timestamp('last_login_at')->nullable()->after('access_expires_at');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->unsignedInteger('failed_login_count')->default(0)->after('last_login_ip');
            $table->timestamp('suspended_at')->nullable()->after('failed_login_count');
            $table->index(['status', 'access_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['status', 'access_expires_at']);
            $table->dropColumn(['status', 'access_expires_at', 'last_login_at', 'last_login_ip', 'failed_login_count', 'suspended_at']);
        });
    }
};
