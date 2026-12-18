<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_settings', function (Blueprint $table): void {
            $table->boolean('alerts_devices_enabled')->default(true);
            $table->boolean('alerts_services_enabled')->default(true);
            $table->boolean('alerts_resources_enabled')->default(true);
            $table->boolean('alerts_ftp_enabled')->default(true);
            $table->boolean('alerts_mega_enabled')->default(true);
            $table->boolean('notices_retention_enabled')->default(true);
        });
        Schema::table('mega_backup_settings', function (Blueprint $table): void {
            $table->timestamp('notification_batch_started_at')->nullable();
            $table->unsignedBigInteger('notification_batch_first_copy_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mega_backup_settings', function (Blueprint $table): void {
            $table->dropColumn(['notification_batch_started_at', 'notification_batch_first_copy_id']);
        });
        Schema::table('notification_settings', function (Blueprint $table): void {
            $table->dropColumn(['alerts_devices_enabled', 'alerts_services_enabled', 'alerts_resources_enabled',
                'alerts_ftp_enabled', 'alerts_mega_enabled', 'notices_retention_enabled']);
        });
    }
};
