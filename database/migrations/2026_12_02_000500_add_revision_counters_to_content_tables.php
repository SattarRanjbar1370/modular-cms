<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'pages'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'revision_version')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->unsignedInteger('revision_version')->default(0)->after('lock_version');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['pages', 'posts'] as $tableName) {
            if (Schema::hasColumn($tableName, 'revision_version')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('revision_version');
                });
            }
        }
    }
};
