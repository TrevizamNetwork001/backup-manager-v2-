<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('backup_policies')
            ->where('name', 'FiberHome OLT Telnet')
            ->where('method', 'telnet_pull')
            ->where('vendor_scope', 'FiberHome')
            ->where('platform_scope', 'olt')
            ->update(['name' => 'FiberHome OLT', 'updated_at' => now()]);

        DB::table('backup_policies')
            ->where('name', 'A10 Backup Completo')
            ->where('method', 'a10_system')
            ->where('vendor_scope', 'A10 Networks')
            ->update(['name' => 'A10 Backup do Sistema', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Preserve policy names that may have been edited after this update.
    }
};
