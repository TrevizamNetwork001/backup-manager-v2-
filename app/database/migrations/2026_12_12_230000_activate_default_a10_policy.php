<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('backup_policies')->where('name', 'A10 Backup Completo')
            ->where('method', 'a10_system')->where('artifact_mode', 'binary')
            ->where('vendor_scope', 'A10 Networks')->where('platform_scope', 'network')
            ->where('is_active', false)->whereNull('archived_at')
            ->whereNotIn('id', DB::table('device_backup_policies')->select('backup_policy_id'))
            ->update(['is_active' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Preserve the current operational choice after this data update.
    }
};
