<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mega_backup_settings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->uuid('instance_id')->unique();
            $table->string('account_email', 254)->nullable();
            $table->string('folder', 80)->default('BackupManager');
            $table->boolean('enabled')->default(false);
            $table->boolean('copy_devices')->default(true);
            $table->boolean('copy_system')->default(true);
            $table->string('scheduled_time', 5)->default('03:30');
            $table->unsignedSmallInteger('retention_days')->default(30);
            $table->unsignedSmallInteger('retention_count')->default(10);
            $table->timestamp('run_requested_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->string('last_error', 80)->nullable();
            $table->timestamps();
        });
        DB::table('mega_backup_settings')->insert([
            'id' => 1,
            'instance_id' => (string) Str::uuid(),
            'folder' => 'BackupManager',
            'enabled' => false,
            'copy_devices' => true,
            'copy_system' => true,
            'scheduled_time' => '03:30',
            'retention_days' => 30,
            'retention_count' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('mega_backup_copies', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->string('account_email', 254);
            $table->foreignId('backup_artifact_id')->nullable()->constrained('backup_artifacts')->nullOnDelete();
            $table->unsignedBigInteger('device_id')->nullable();
            $table->string('file_name', 190);
            $table->string('remote_path', 400)->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->timestamps();
            $table->unique(['account_email', 'backup_artifact_id']);
            $table->index(['status', 'next_attempt_at']);
            $table->index(['kind', 'device_id', 'verified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mega_backup_copies');
        Schema::dropIfExists('mega_backup_settings');
    }
};
