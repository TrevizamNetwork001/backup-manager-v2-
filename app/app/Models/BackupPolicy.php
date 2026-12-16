<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupPolicy extends Model
{
    public const METHODS = ['ssh_pull', 'telnet_pull', 'ftp_push', 'a10_system'];

    public const ARTIFACT_MODES = ['config', 'binary', 'both'];

    public const SCHEDULE_TYPES = ['manual', 'daily', 'weekly', 'every_15_days'];

    public const WEEKDAYS = [1 => 'Segunda-feira', 2 => 'Terça-feira', 3 => 'Quarta-feira', 4 => 'Quinta-feira', 5 => 'Sexta-feira', 6 => 'Sábado', 7 => 'Domingo'];

    protected $fillable = [
        'name', 'method', 'artifact_mode', 'schedule_type', 'schedule_time',
        'schedule_weekday', 'schedule_start_date', 'schedule_changed_at', 'retention_days', 'retention_count', 'notes', 'is_active', 'archived_at',
        'vendor_scope', 'platform_scope', 'fiberhome_transfer',
    ];

    protected function casts(): array
    {
        return [
            'schedule_weekday' => 'integer',
            'schedule_changed_at' => 'datetime',
            'retention_days' => 'integer',
            'retention_count' => 'integer',
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function deviceBackupPolicies(): HasMany
    {
        return $this->hasMany(DeviceBackupPolicy::class);
    }

    public function credentialType(): string
    {
        return match ($this->method) {
            'ssh_pull' => 'ssh',
            'telnet_pull' => 'telnet',
            'a10_system' => 'ssh',
            'ftp_push' => 'none',
            default => throw new \LogicException('Método de backup inválido.'),
        };
    }

    public function supportsDevice(Device $device): bool
    {
        return (! $this->vendor_scope || mb_strtolower(Device::normalizeVendor($device->vendor)) === mb_strtolower($this->vendor_scope))
            && (! $this->platform_scope || $device->platform === $this->platform_scope);
    }
}
