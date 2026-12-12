<?php

namespace Tests\Feature;

use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\FtpAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\ArtifactStorage;
use App\Services\EngineJobService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HillstoneFtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_stoneos_ftp_configuration_is_stored_for_its_own_device(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $device = Device::create([
            'site_id' => $site->id, 'name' => 'CGNAT-HILLSTONE', 'management_ip' => '192.0.2.10',
            'vendor' => 'Hillstone', 'model' => 'SG-6000-E5760P', 'platform' => 'network', 'is_active' => true,
        ]);
        $policy = BackupPolicy::create([
            'name' => 'Hillstone FTP', 'method' => 'ftp_push', 'artifact_mode' => 'config',
            'schedule_type' => 'manual', 'vendor_scope' => 'Hillstone', 'platform_scope' => 'network', 'is_active' => true,
        ]);

        $this->assertTrue($device->isBackupFtpEligible());
        $this->assertTrue($device->acceptsFtpPolicy($policy));
        $this->assertTrue(Device::pushesOnlyOnConfigChange('Hillstone', 'network'));
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('devices.index'))->assertOk()->assertSee('Preparar Hillstone FTP');
        $this->post(route('ftp.store'), [
            'purpose' => 'backup', 'device_id' => $device->id, 'username' => 'hillstone_backup',
            'password' => 'SyntheticPassword123!', 'password_confirmation' => 'SyntheticPassword123!',
        ])->assertOk();
        $account = FtpAccount::where('device_id', $device->id)->firstOrFail();
        DB::table('ftp_accounts')->where('id', $account->id)->update(['provisioned_at' => now()]);
        $withoutPolicy = app(EngineJobService::class)->receiveFtp($device->id, bin2hex(random_bytes(16)),
            'config.1', time(), bin2hex(random_bytes(16)));
        $this->assertSame('rejected', $withoutPolicy['status']);
        $this->assertSame('missing_backup_policy', $withoutPolicy['error_code']);
        DeviceBackupPolicy::create([
            'device_id' => $device->id, 'backup_policy_id' => $policy->id, 'credential_id' => null, 'is_active' => true,
        ]);

        $root = sys_get_temp_dir().'/hillstone-ftp-test-'.bin2hex(random_bytes(8));
        File::makeDirectory($root, 0700);
        config()->set('backup.storage_root', $root);
        try {
            $worker = bin2hex(random_bytes(16));
            $received = app(EngineJobService::class)->receiveFtp($device->id, bin2hex(random_bytes(16)),
                'config.1', time(), $worker);
            $this->assertSame('running', $received['status']);
            $this->assertSame($account->id, $received['ftp_account_id']);
            $this->assertStringEndsWith('.cfg', $received['relative_path']);

            $path = $root.'/'.$received['relative_path'];
            File::makeDirectory(dirname($path), 0700, true);
            file_put_contents($path, "Hillstone StoneOS configuration test\n");
            $artifact = app(EngineJobService::class)->complete($received['id'], $received['relative_path'], $worker);

            $this->assertSame('succeeded', BackupExecution::findOrFail($received['id'])->status);
            $this->assertSame('config.1', $artifact->original_filename);
            $this->assertSame('valid', app(ArtifactStorage::class)->verify($artifact)['result']);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
