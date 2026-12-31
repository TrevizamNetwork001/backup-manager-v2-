<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mega_backup_settings', function (Blueprint $table): void {
            $table->string('last_urgent_fingerprint', 64)->nullable();
        });
        Schema::table('mega_backup_copies', function (Blueprint $table): void {
            $table->string('urgent_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mega_backup_copies', function (Blueprint $table): void {
            $table->dropColumn('urgent_fingerprint');
        });
        Schema::table('mega_backup_settings', function (Blueprint $table): void {
            $table->dropColumn('last_urgent_fingerprint');
        });
    }
};
