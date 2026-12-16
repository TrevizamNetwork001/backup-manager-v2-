<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            if (! DB::table('backup_policies')->exists() ||
                DB::table('backup_policies')->where('method', 'ftp_push')
                    ->where('artifact_mode', 'config')->where('schedule_type', 'manual')
                    ->whereNull('vendor_scope')->whereNull('platform_scope')
                    ->where('is_active', true)->whereNull('archived_at')->exists()) {
                return;
            }

            $now = now();
            DB::table('backup_policies')->insert([
                'name' => 'FTP Geral', 'method' => 'ftp_push', 'artifact_mode' => 'config',
                'schedule_type' => 'manual', 'retention_days' => 30,
                'vendor_scope' => null, 'platform_scope' => null,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        // Preserve a policy that may have been linked or customized after creation.
    }
};
