<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $policies = DB::table('backup_policies')->where('method', 'ssh_pull')
                ->where('vendor_scope', 'Huawei')->whereNull('archived_at')->orderBy('id')->get();
            $target = $policies->firstWhere('name', 'Huawei OLT SSH')
                ?? $policies->firstWhere('name', 'Huawei SSH');
            if (! $target || $target->artifact_mode !== 'config') {
                return;
            }

            foreach ($policies as $source) {
                if ($source->id === $target->id || $source->name !== 'Huawei Roteadores e Switches SSH'
                    || $source->artifact_mode !== 'config' || $source->retention_days !== $target->retention_days
                    || $source->retention_count !== $target->retention_count) {
                    continue;
                }

                $links = DB::table('device_backup_policies')->where('backup_policy_id', $source->id)
                    ->whereNull('archived_at')->orderBy('id')->get();
                foreach ($links as $link) {
                    if (DB::table('backup_executions')->where('device_backup_policy_id', $link->id)
                        ->whereIn('status', ['pending', 'queued', 'running', 'retry_wait'])->exists()) {
                        continue;
                    }
                    $device = DB::table('devices')->where('id', $link->device_id)->lockForUpdate()->first();
                    if (! $device || mb_strtolower(trim((string) $device->vendor)) !== 'huawei') {
                        continue;
                    }
                    $existing = DB::table('device_backup_policies')->where('device_id', $link->device_id)
                        ->where('backup_policy_id', $target->id)->lockForUpdate()->first();
                    if ($existing && $existing->archived_at === null) {
                        continue;
                    }
                    $now = now();
                    if ($existing) {
                        DB::table('device_backup_policies')->where('id', $existing->id)->update([
                            'credential_id' => $link->credential_id, 'is_active' => $link->is_active,
                            'archived_at' => null, 'updated_at' => $now,
                        ]);
                    } else {
                        DB::table('device_backup_policies')->insert([
                            'device_id' => $link->device_id, 'backup_policy_id' => $target->id,
                            'credential_id' => $link->credential_id, 'is_active' => $link->is_active,
                            'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                    DB::table('device_backup_policies')->where('id', $link->id)->update([
                        'is_active' => false, 'archived_at' => $now, 'updated_at' => $now,
                    ]);
                }
                if (! DB::table('device_backup_policies')->where('backup_policy_id', $source->id)
                    ->whereNull('archived_at')->exists()) {
                    DB::table('backup_policies')->where('id', $source->id)->update([
                        'is_active' => false, 'archived_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            DB::table('backup_policies')->where('id', $target->id)->update([
                'name' => 'Huawei SSH', 'platform_scope' => null, 'updated_at' => now(),
            ]);
            DB::table('backup_policies')->where('method', 'ssh_pull')->whereNull('archived_at')
                ->whereNotNull('platform_scope')->where('vendor_scope', '!=', 'Huawei')
                ->update(['platform_scope' => null, 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Preserve links and execution history; reversing a consolidation requires review.
    }
};
