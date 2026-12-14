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
        BackupPolicy::query()->insert([
            ['name' => 'MikroTik SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '03:00', 'retention_days' => 30, 'vendor_scope' => 'MikroTik', 'platform_scope' => 'network', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Huawei Roteadores e Switches SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '03:00', 'retention_days' => 30, 'vendor_scope' => 'Huawei', 'platform_scope' => 'network', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Huawei FTP', 'method' => 'ftp_push', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'Huawei', 'platform_scope' => null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Huawei OLT SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'Huawei', 'platform_scope' => 'olt', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'OLT-VSOL', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'daily', 'schedule_time' => '02:00', 'retention_days' => 30, 'vendor_scope' => 'VSOL', 'platform_scope' => 'olt', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'MikroTik FTP', 'method' => 'ftp_push', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'MikroTik', 'platform_scope' => 'network', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'ZTE FTP', 'method' => 'ftp_push', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'ZTE', 'platform_scope' => 'olt', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Hillstone FTP', 'method' => 'ftp_push', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'Hillstone', 'platform_scope' => 'network', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'A10 Backup Completo', 'method' => 'a10_system', 'artifact_mode' => 'binary', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'ZTE SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'ZTE', 'platform_scope' => 'olt', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'FiberHome OLT Telnet', 'method' => 'telnet_pull', 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'schedule_time' => null, 'retention_days' => 30, 'vendor_scope' => 'FiberHome', 'platform_scope' => 'olt', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }
}
