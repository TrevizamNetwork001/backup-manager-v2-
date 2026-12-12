<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ftp_received_files', function (Blueprint $table): void {
            $table->timestamp('reprocess_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ftp_received_files', function (Blueprint $table): void {
            $table->dropColumn('reprocess_requested_at');
        });
    }
};
