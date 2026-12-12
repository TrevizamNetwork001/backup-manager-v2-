<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            if (! DB::table('backup_policies')->exists() ||
                DB::table('backup_policies')->where('method', 'a10_system')->exists()) {
                return;
            }

            $now = now();
            DB::table('backup_policies')->insert([
                'name' => 'A10 TH1040', 'method' => 'a10_system', 'artifact_mode' => 'binary',
                'schedule_type' => 'manual', 'retention_days' => 30,
                'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network',
                'is_active' => (bool) config('backup.a10_enabled'),
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        // Preserve policies that may have been linked or customized after creation.
    }
};
