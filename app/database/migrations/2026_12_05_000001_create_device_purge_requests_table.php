<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_purge_requests', function (Blueprint $table) {
            $table->foreignId('device_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('ftp_account_id')->nullable();
            $table->string('ftp_username', 32)->nullable();
            $table->json('execution_ids');
            $table->json('artifact_ids');
            $table->ipAddress('ip_address')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });
        Schema::create('device_purge_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('device_id');
            $table->string('relative_path', 255)->unique();
            $table->unsignedBigInteger('inode');
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256', 64);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('device_purge_files')->exists() ||
            DB::table('device_purge_requests')->exists()) {
            throw new RuntimeException('Há exclusões de equipamentos pendentes.');
        }
        Schema::dropIfExists('device_purge_files');
        Schema::dropIfExists('device_purge_requests');
    }
};
