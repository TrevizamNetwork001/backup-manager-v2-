<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('backup_policies')->where('method', 'ssh_pull')->where('vendor_scope', 'ZTE')
            ->whereNull('archived_at')->update(['platform_scope' => 'olt', 'updated_at' => now()]);

        DB::table('backup_policies')->where('method', 'ssh_pull')->where('vendor_scope', 'ZTE')
            ->where('name', 'ZTE SSH')->whereNull('archived_at')
            ->update(['name' => 'ZTE OLT SSH', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Do not broaden compatibility or overwrite policy names changed by operators.
    }
};
