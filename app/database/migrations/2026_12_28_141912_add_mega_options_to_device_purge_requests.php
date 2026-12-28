<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_purge_requests', function (Blueprint $table): void {
            $table->boolean('delete_mega_copies')->default(false);
            $table->string('mega_account_email', 254)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('device_purge_requests')->where('delete_mega_copies', true)->exists()) {
            throw new RuntimeException('Há exclusões pendentes com cópias MEGA selecionadas.');
        }
        Schema::table('device_purge_requests', function (Blueprint $table): void {
            $table->dropColumn(['delete_mega_copies', 'mega_account_email']);
        });
    }
};
