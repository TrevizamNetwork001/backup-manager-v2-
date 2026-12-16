<?php

namespace App\Services;

use App\Models\BackupPolicy;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HuaweiFtpBackupPolicy
{
    public function compatible(DeviceBackupPolicy $association): bool
    {
        $policy = $association->backupPolicy;

        return $policy?->is_active && $policy->archived_at === null &&
            $policy->supportsDevice($association->device) && $policy->method === 'ftp_push' &&
            $policy->artifact_mode === 'config' && $policy->schedule_type === 'manual' &&
            $association->credential_id === null;
    }

    public function active(Device $device): ?DeviceBackupPolicy
    {
        return $device->deviceBackupPolicies()->with('backupPolicy')->where('is_active', true)->whereNull('archived_at')
            ->orderBy('id')->get()->first(fn ($association) => $this->compatible($association));
    }

    public function ensure(Device $device): DeviceBackupPolicy
    {
        return DB::transaction(function () use ($device) {
            $locked = Device::query()->lockForUpdate()->findOrFail($device->id);
            if (! $locked->is_active || ! $locked->isBackupFtpEligible()) {
                throw new \InvalidArgumentException('Equipamento incompatível com backup FTP.');
            }
            if ($active = $this->active($locked)) {
                return $active;
            }
            if (DeviceBackupPolicy::hasActiveMethod($locked->id, 'ftp_push')) {
                throw ValidationException::withMessages([
                    'device_id' => 'Este equipamento já possui uma política FTP ativa incompatível. Desative o vínculo antigo antes de preparar outra política FTP.',
                ]);
            }

            // A device lock serializes account creation and explicit preparation.
            $inactive = $locked->deviceBackupPolicies()->with('backupPolicy')->where('is_active', false)->whereNull('archived_at')
                ->orderBy('id')->get()->first(fn ($association) => $this->compatible($association));
            if ($inactive) {
                $inactive->is_active = true;
                $inactive->save();

                return $inactive;
            }
            $policy = BackupPolicy::query()->where('is_active', true)->whereNull('archived_at')->where('method', 'ftp_push')
                ->where('artifact_mode', 'config')->where('schedule_type', 'manual')
                ->whereNull('vendor_scope')->whereNull('platform_scope')
                ->orderBy('id')->first();
            if ($policy) {
                $archived = $locked->deviceBackupPolicies()->where('backup_policy_id', $policy->id)
                    ->whereNotNull('archived_at')->whereNull('credential_id')->first();
                if ($archived) {
                    $archived->update(['archived_at' => null, 'is_active' => true]);

                    return $archived;
                }
            }
            if (! $policy) {
                if (BackupPolicy::query()->where('method', 'ftp_push')->whereNull('vendor_scope')
                    ->whereNull('platform_scope')->whereNull('archived_at')->exists()) {
                    throw ValidationException::withMessages(['device_id' => 'Ative a política FTP Geral antes de preparar o backup deste equipamento.']);
                }
                $policy = BackupPolicy::create(['name' => 'FTP Geral', 'method' => 'ftp_push',
                    'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 30,
                    'vendor_scope' => null, 'platform_scope' => null, 'is_active' => true]);
            }

            return DeviceBackupPolicy::create(['device_id' => $locked->id, 'backup_policy_id' => $policy->id,
                'credential_id' => null, 'is_active' => true]);
        });
    }
}
