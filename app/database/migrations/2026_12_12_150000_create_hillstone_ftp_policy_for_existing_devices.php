<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $devices = DB::table('devices')->where('vendor', 'Hillstone')->where('platform', 'network')
                ->where('is_active', true)->pluck('id');
            if ($devices->isEmpty()) {
                return;
            }

            $unlinkedDevices = $devices->reject(fn ($deviceId) => DB::table('device_backup_policies as association')
                ->join('backup_policies as policy', 'policy.id', '=', 'association.backup_policy_id')
                ->where('association.device_id', $deviceId)->where('policy.method', 'ftp_push')->exists());
            if ($unlinkedDevices->isEmpty()) {
                return;
            }

            $policy = DB::table('backup_policies')->where('vendor_scope', 'Hillstone')
                ->where('platform_scope', 'network')->where('method', 'ftp_push')
                ->where('artifact_mode', 'config')->where('schedule_type', 'manual')
                ->where('is_active', true)->whereNull('archived_at')->orderBy('id')->first();
            $now = now();
            $policyId = $policy?->id ?? DB::table('backup_policies')->insertGetId([
                'name' => 'Hillstone FTP', 'vendor_scope' => 'Hillstone', 'platform_scope' => 'network',
                'method' => 'ftp_push', 'artifact_mode' => 'config', 'schedule_type' => 'manual',
                'retention_days' => 30, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

            foreach ($unlinkedDevices as $deviceId) {
                DB::table('device_backup_policies')->insert([
                    'device_id' => $deviceId, 'backup_policy_id' => $policyId,
                    'credential_id' => null, 'is_active' => true,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        // Preserve policies and associations that may already contain backup history.
    }
};
