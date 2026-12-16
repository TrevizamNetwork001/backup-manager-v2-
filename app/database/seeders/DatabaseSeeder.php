<?php

namespace Database\Seeders;

use App\Models\BackupPolicy;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (BackupPolicy::query()->exists()) {
            return;
        }

        $now = now();
        $policies = [
            ['name' => 'MikroTik SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '02:00', 'retention_days' => 30, 'vendor_scope' => 'MikroTik', 'platform_scope' => null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Huawei SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '01:00', 'retention_days' => 30, 'vendor_scope' => 'Huawei', 'platform_scope' => null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'FTP Geral', 'method' => 'ftp_push', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => null, 'platform_scope' => null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'OLT-VSOL', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '02:00', 'retention_days' => 30, 'vendor_scope' => 'VSOL', 'platform_scope' => null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'A10 Backup do Sistema', 'method' => 'a10_system', 'artifact_mode' => 'binary', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'ZTE OLT SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '01:30', 'retention_days' => 30, 'vendor_scope' => 'ZTE', 'platform_scope' => 'olt', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'FiberHome OLT', 'method' => 'telnet_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '01:00', 'fiberhome_transfer' => 'ftp', 'retention_days' => 30, 'vendor_scope' => 'FiberHome', 'platform_scope' => 'olt', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ];

        BackupPolicy::query()->insert(array_map(
            static fn (array $policy): array => $policy + ['fiberhome_transfer' => 'terminal'],
            $policies
        ));
    }
}
