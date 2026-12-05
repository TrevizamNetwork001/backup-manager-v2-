<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_policies', function (Blueprint $table) {
            $table->string('vendor_scope', 100)->nullable();
            $table->string('platform_scope', 20)->nullable();
        });

        foreach ([
            'A10 Networks' => ['A10 TH1040'],
            'MikroTik' => ['MikroTik SSH', 'MikroTik FTP'],
            'Huawei' => ['Huawei SSH', 'Huawei Roteadores e Switches SSH', 'Huawei OLT SSH', 'Huawei Switch SSH', 'Huawei Roteador SSH', 'Huawei FTP'],
            'VSOL' => ['OLT-VSOL'],
            'ZTE' => ['ZTE SSH', 'ZTE FTP'],
        ] as $vendor => $names) {
            DB::table('backup_policies')->whereIn('name', $names)->update(['vendor_scope' => $vendor]);
        }

        DB::table('backup_policies')->whereIn('name', [
            'A10 TH1040', 'MikroTik SSH', 'MikroTik FTP', 'Huawei SSH', 'Huawei Roteadores e Switches SSH',
            'Huawei Switch SSH', 'Huawei Roteador SSH',
        ])->update(['platform_scope' => 'network']);
        DB::table('backup_policies')->whereIn('name', [
            'Huawei OLT SSH', 'OLT-VSOL', 'ZTE SSH', 'ZTE FTP',
        ])->update(['platform_scope' => 'olt']);
    }

    public function down(): void
    {
        Schema::table('backup_policies', function (Blueprint $table) {
            $table->dropColumn(['vendor_scope', 'platform_scope']);
        });
    }
};
