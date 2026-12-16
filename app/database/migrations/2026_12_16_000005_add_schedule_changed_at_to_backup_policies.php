<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_policies', function (Blueprint $table): void {
            $table->timestamp('schedule_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('backup_policies', function (Blueprint $table): void {
            $table->dropColumn('schedule_changed_at');
        });
    }
};
