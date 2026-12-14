<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            if (! DB::table('backup_policies')->exists() ||
                DB::table('backup_policies')->where('method', 'telnet_pull')
                    ->where('vendor_scope', 'FiberHome')->where('platform_scope', 'olt')->exists()) {
                return;
            }

            $now = now();
            DB::table('backup_policies')->insert([
                'name' => 'FiberHome OLT Telnet', 'method' => 'telnet_pull',
                'artifact_mode' => 'config', 'schedule_type' => 'manual',
                'retention_days' => 30, 'vendor_scope' => 'FiberHome',
                'platform_scope' => 'olt', 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        // Preserve policies that may have been linked or customized after creation.
    }
};
