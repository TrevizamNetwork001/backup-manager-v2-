<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mega_backup_settings', function (Blueprint $table): void {
            $table->string('last_system_fingerprint', 64)->nullable();
            $table->string('detected_system_fingerprint', 64)->nullable();
            $table->timestamp('detected_system_at')->nullable();
        });
        Schema::table('mega_backup_copies', function (Blueprint $table): void {
            $table->string('content_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mega_backup_copies', function (Blueprint $table): void {
            $table->dropColumn('content_fingerprint');
        });
        Schema::table('mega_backup_settings', function (Blueprint $table): void {
            $table->dropColumn(['last_system_fingerprint', 'detected_system_fingerprint', 'detected_system_at']);
        });
    }
};
