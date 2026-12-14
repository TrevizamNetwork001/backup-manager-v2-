<?php

namespace Tests\Feature;

use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Credential;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\FtpAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\EngineJobService;
use App\Services\TelnetCredentialProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class FiberHomeTelnetTest extends TestCase
{
    use RefreshDatabase;

    public function test_fiberhome_telnet_policy_queues_and_stores_a_config_backup(): void
    {
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create([
            'site_id' => $site->id, 'name' => 'OLT FiberHome', 'management_ip' => '192.0.2.40',
            'vendor' => 'FiberHome', 'platform' => 'olt', 'model' => 'AN5116-06', 'is_active' => true,
        ]);
        $credential = new Credential([
            'device_id' => $device->id, 'name' => 'Telnet OLT', 'type' => 'telnet',
            'username' => 'test-user', 'port' => 7624, 'is_active' => true,
        ]);
        $credential->secret = 'test-secret';
        $credential->save();
        $policy = BackupPolicy::create([
            'name' => 'FiberHome OLT Telnet', 'method' => 'telnet_pull', 'artifact_mode' => 'config',
            'schedule_type' => 'manual', 'retention_days' => 30, 'vendor_scope' => 'FiberHome',
            'platform_scope' => 'olt', 'is_active' => true,
        ]);

        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('backup-policies.associations.store', $policy), [
            'device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $association = DeviceBackupPolicy::firstOrFail();
        $this->get(route('devices.index'))->assertOk()->assertSee('Testar backup Telnet');
        $this->post(route('backup-policies.associations.executions.store', [$policy, $association]), [
            'run_now' => 1,
        ])->assertRedirect();
        $execution = BackupExecution::firstOrFail();
        $this->assertSame('queued', $execution->status);
        $engine = app(EngineJobService::class);
        $engine->claim();
        $payload = $engine->job($execution->id);
        $this->assertTrue($payload['eligible']);
        $this->assertSame('telnet_pull', $payload['method']);
        $this->assertSame(7624, $payload['port']);
        $this->assertSame('test-secret', $engine->secret($execution->id));

        $root = sys_get_temp_dir().'/fiberhome-telnet-test-'.bin2hex(random_bytes(8));
        mkdir($root, 0700);
        config()->set('backup.storage_root', $root);
        $relative = $engine->relativePath($execution);
        $this->assertStringEndsWith('.cfg', $relative);
        $path = $root.'/'.$relative;
        mkdir(dirname($path), 0700, true);
        try {
            $contents = "!WOS system config file\nset card_auth slot 11 type gcob\nset auto_save enable period 1440\n";
            file_put_contents($path, $contents);
            $artifact = $engine->complete($execution->id, $relative);
            $this->assertSame('succeeded', $execution->fresh()->status);
            $this->assertSame(hash('sha256', $contents), $artifact->sha256);
        } finally {
            unlink($path);
            $dir = dirname($path);
            while ($dir !== $root) {
                rmdir($dir);
                $dir = dirname($dir);
            }
            rmdir($root);
        }
    }

    public function test_ssh_policy_rejects_fiberhome_telnet_credential(): void
    {
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create([
            'site_id' => $site->id, 'name' => 'OLT FiberHome', 'management_ip' => '192.0.2.41',
            'vendor' => 'FiberHome', 'platform' => 'olt', 'is_active' => true,
        ]);
        $credential = new Credential([
            'device_id' => $device->id, 'name' => 'Telnet OLT', 'type' => 'telnet',
            'username' => 'test-user', 'port' => 7624, 'is_active' => true,
        ]);
        $credential->secret = 'test-secret';
        $credential->save();
        $policy = BackupPolicy::create([
            'name' => 'SSH OLT', 'method' => 'ssh_pull', 'artifact_mode' => 'config',
            'schedule_type' => 'manual', 'retention_days' => 30, 'is_active' => true,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('backup-policies.associations.store', $policy), [
                'device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => 1,
            ])->assertSessionHasErrors('credential_id');
        $this->assertDatabaseCount('device_backup_policies', 0);
    }

    public function test_telnet_credential_uses_the_connection_test_flow(): void
    {
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create([
            'site_id' => $site->id, 'name' => 'OLT FiberHome', 'management_ip' => '192.0.2.42',
            'vendor' => 'FiberHome', 'platform' => 'olt', 'is_active' => true,
        ]);
        $credential = new Credential([
            'device_id' => $device->id, 'name' => 'Telnet OLT', 'type' => 'telnet',
            'username' => 'test-user', 'port' => 7624, 'is_active' => true,
        ]);
        $credential->secret = 'test-secret';
        $credential->save();
        $this->mock(TelnetCredentialProbe::class)
            ->shouldReceive('test')->once()->andReturn(['success' => true, 'code' => 'ok', 'latency_ms' => 25]);

        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('credentials.edit', $credential))
            ->assertOk()->assertSee('Testar conexão TELNET');
        $this->postJson(route('credentials.ssh-test'), [
            'credential_id' => $credential->id, 'device_id' => $device->id,
            'type' => 'telnet', 'username' => 'test-user', 'port' => 7624,
        ])->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Conexão e autenticação TELNET validadas.');
    }

    public function test_hybrid_policy_requires_ftp_account_and_exposes_secret_only_to_worker(): void
    {
        config()->set('backup.ftp_host', '192.0.2.10');
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'OLT FiberHome',
            'management_ip' => '192.0.2.44', 'vendor' => 'FiberHome', 'platform' => 'olt', 'is_active' => true]);
        $credential = new Credential(['device_id' => $device->id, 'name' => 'Telnet',
            'type' => 'telnet', 'username' => 'operator', 'port' => 7624, 'is_active' => true]);
        $credential->secret = 'TelnetPassword123';
        $credential->save();
        $policy = BackupPolicy::create(['name' => 'FiberHome OLT Telnet', 'method' => 'telnet_pull',
            'fiberhome_transfer' => 'ftp', 'artifact_mode' => 'config', 'schedule_type' => 'manual',
            'retention_days' => 30, 'vendor_scope' => 'FiberHome', 'platform_scope' => 'olt', 'is_active' => true]);
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('backup-policies.associations.store', $policy), [
            'device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => 1,
        ])->assertSessionHasErrors('device_id');

        $account = new FtpAccount(['device_id' => $device->id, 'account_uuid' => (string) Str::uuid(),
            'home_layout' => 'account', 'purpose' => 'backup', 'username' => 'oltuser', 'is_active' => true]);
        $account->secret = 'Password1234';
        $account->provisioned_at = now();
        $account->save();
        $this->post(route('backup-policies.associations.store', $policy), [
            'device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $association = DeviceBackupPolicy::firstOrFail();
        $execution = BackupExecution::create(['device_backup_policy_id' => $association->id,
            'backup_policy_id' => $policy->id, 'device_id' => $device->id, 'credential_id' => $credential->id,
            'origin' => 'manual', 'status' => 'queued', 'attempt' => 1]);
        $worker = str_repeat('a', 32);
        $engine = app(EngineJobService::class);
        $engine->claim($worker);
        $job = $engine->job($execution->id);
        $this->assertTrue($job['eligible']);
        $this->assertSame('ftp', $job['fiberhome_transfer']);
        $this->assertSame('bm-exec-'.$execution->id.'.cfg', $job['ftp_filename']);
        $this->assertSame('Password1234', $engine->ftpSecret($execution->id, $worker));
        $this->assertArrayNotHasKey('ftp_secret', $job);
        Artisan::call('ftp:expected');
        $expected = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($job['ftp_filename'], $expected[0]['filename']);
        $root = sys_get_temp_dir().'/fiberhome-ftp-test-'.bin2hex(random_bytes(8));
        mkdir($root, 0700);
        config()->set('backup.storage_root', $root);
        $relative = $engine->relativePath($execution);
        $path = $root.'/'.$relative;
        mkdir(dirname($path), 0700, true);
        try {
            $contents = "!WOS system config file\nset card_auth slot 11 type gcob\nset auto_save enable period 1440\n".str_repeat('set config value 1'."\n", 12);
            file_put_contents($path, $contents);
            $artifact = $engine->complete($execution->id, $relative, $worker);
            $receipt = DB::table('ftp_received_files')->where('ftp_account_id', $account->id)->sole();
            $this->assertSame('stored', $receipt->status);
            $this->assertSame($job['ftp_filename'], $receipt->original_filename);
            $this->assertSame($artifact->sha256, $receipt->sha256);
            $this->assertSame($artifact->relative_path, $receipt->relative_path);
            $this->assertSame($account->id, $execution->fresh()->ftp_account_id);
            $this->get(route('ftp.show', $account))->assertOk()->assertSee(basename($relative))
                ->assertDontSee($job['ftp_filename'])->assertDontSee('Nunca recebeu')
                ->assertDontSee('Nenhum arquivo recebido.');
            $this->get(route('dashboard'))->assertOk()->assertSee(basename($relative))
                ->assertDontSee($job['ftp_filename']);
        } finally {
            unlink($path);
            $dir = dirname($path);
            while ($dir !== $root) {
                rmdir($dir);
                $dir = dirname($dir);
            }
            rmdir($root);
        }
        $this->expectException(\RuntimeException::class);
        $engine->ftpSecret($execution->id, str_repeat('b', 32));
    }

    public function test_one_fiberhome_policy_can_select_terminal_or_ftp_transfer(): void
    {
        $policy = BackupPolicy::create(['name' => 'FiberHome OLT Telnet', 'method' => 'telnet_pull',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 30,
            'vendor_scope' => 'FiberHome', 'platform_scope' => 'olt', 'is_active' => true]);
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('backup-policies.edit', $policy))->assertOk()
            ->assertSee('Ler configuração pelo terminal')->assertSee('Disparar envio FTP pela OLT');
        $fields = ['name' => $policy->name, 'method' => 'telnet_pull', 'artifact_mode' => 'config',
            'schedule_type' => 'manual', 'retention_days' => 30, 'vendor_scope' => 'FiberHome',
            'platform_scope' => 'olt', 'is_active' => 1];
        $this->put(route('backup-policies.update', $policy), $fields + ['fiberhome_transfer' => 'ftp'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ftp', $policy->fresh()->fiberhome_transfer);
        $this->put(route('backup-policies.update', $policy), $fields + ['fiberhome_transfer' => 'invalid'])
            ->assertSessionHasErrors('fiberhome_transfer');
    }
}
