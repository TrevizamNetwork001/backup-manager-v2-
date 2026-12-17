<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_backup_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('account_type', 20)->default('personal');
            $table->string('client_id', 100)->nullable();
            $table->text('client_secret')->nullable();
            $table->text('refresh_token')->nullable();
            $table->boolean('enabled')->default(false);
            $table->string('scheduled_time', 5)->default('03:30');
            $table->timestamp('run_requested_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->string('last_file_name', 180)->nullable();
            $table->string('last_error', 80)->nullable();
            $table->timestamps();
        });
        DB::table('system_backup_settings')->insert([
            'id' => 1, 'account_type' => 'personal', 'enabled' => false,
            'scheduled_time' => '03:30', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('system_backup_settings');
    }
};
