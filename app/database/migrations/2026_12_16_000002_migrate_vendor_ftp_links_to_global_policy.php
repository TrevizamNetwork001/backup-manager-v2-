<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $global = DB::table('backup_policies')->where('method', 'ftp_push')
                ->where('artifact_mode', 'config')->where('schedule_type', 'manual')
                ->whereNull('vendor_scope')->whereNull('platform_scope')
                ->where('is_active', true)->whereNull('archived_at')->orderBy('id')->first();
            if (! $global) {
                return;
            }

            $policies = DB::table('backup_policies')->where('method', 'ftp_push')
                ->where('artifact_mode', 'config')->where('schedule_type', 'manual')
                ->where('is_active', true)->whereNull('archived_at')
                ->where('id', '!=', $global->id)
                ->where(fn ($query) => $query->whereNotNull('vendor_scope')->orWhereNotNull('platform_scope'))
                ->orderBy('id')->get();

            foreach ($policies as $policy) {
                if ($policy->retention_days !== $global->retention_days ||
                    $policy->retention_count !== $global->retention_count) {
                    continue;
                }

                $associations = DB::table('device_backup_policies')
                    ->where('backup_policy_id', $policy->id)->where('is_active', true)
                    ->whereNull('archived_at')->whereNull('credential_id')->orderBy('id')->get();
                foreach ($associations as $association) {
                    $device = DB::table('devices')->where('id', $association->device_id)
                        ->lockForUpdate()->first();
                    if (! $device || ! $device->is_active || ! in_array($device->platform, ['olt', 'network'], true)) {
                        continue;
                    }
                    $vendor = mb_strtolower(trim((string) $device->vendor));
                    if (($vendor === 'fiberhome' && $device->platform === 'olt') ||
                        ($vendor === 'vsol' && $device->platform === 'olt' &&
                            mb_strtolower(trim((string) $device->model)) === 'v1600gt')) {
                        continue;
                    }
                    if (DB::table('backup_executions')->where('device_backup_policy_id', $association->id)
                        ->whereIn('status', ['pending', 'queued', 'running', 'retry_wait'])->exists()) {
                        continue;
                    }
                    $otherVendorLink = DB::table('device_backup_policies as link')
                        ->join('backup_policies as linked_policy', 'linked_policy.id', '=', 'link.backup_policy_id')
                        ->where('link.device_id', $device->id)->where('link.id', '!=', $association->id)
                        ->where('link.backup_policy_id', '!=', $global->id)
                        ->where('link.is_active', true)->whereNull('link.archived_at')
                        ->where('linked_policy.method', 'ftp_push')->where('linked_policy.is_active', true)
                        ->whereNull('linked_policy.archived_at')->exists();
                    if ($otherVendorLink) {
                        continue;
                    }

                    $target = DB::table('device_backup_policies')->where('device_id', $device->id)
                        ->where('backup_policy_id', $global->id)->lockForUpdate()->first();
                    if ($target && $target->credential_id !== null) {
                        continue;
                    }

                    $now = now();
                    if ($target) {
                        DB::table('device_backup_policies')->where('id', $target->id)
                            ->update(['is_active' => true, 'archived_at' => null, 'updated_at' => $now]);
                    } else {
                        DB::table('device_backup_policies')->insert([
                            'device_id' => $device->id, 'backup_policy_id' => $global->id,
                            'credential_id' => null, 'is_active' => true,
                            'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                    DB::table('device_backup_policies')->where('id', $association->id)
                        ->update(['is_active' => false, 'archived_at' => $now, 'updated_at' => $now]);
                }

                if (! DB::table('device_backup_policies')->where('backup_policy_id', $policy->id)
                    ->whereNull('archived_at')->exists()) {
                    DB::table('backup_policies')->where('id', $policy->id)
                        ->update(['is_active' => false, 'archived_at' => now(), 'updated_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        // Preserve links and backup history; reversing an operational policy switch needs review.
    }
};
