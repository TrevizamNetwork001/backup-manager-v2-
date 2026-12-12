<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            if (DB::table('backup_policies')->where('method', 'a10_system')
                ->where('name', 'A10 Backup Completo')->exists()) {
                return;
            }

            DB::table('backup_policies')->where('method', 'a10_system')
                ->where('name', 'A10 TH1040')
                ->update(['name' => 'A10 Backup Completo', 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Preserve policy names that may have been edited after this update.
    }
};
