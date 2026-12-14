<?php

namespace Tests\Feature;

use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Credential;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\Site;
use App\Models\User;
use App\Services\EngineJobService;
use App\Services\TelnetCredentialProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
