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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackupPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_policies_are_seeded_once_without_creating_a_user(): void
    {
        config()->set('backup.a10_enabled', false);
        $this->seed();
        $this->assertDatabaseCount('backup_policies', 7);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('backup_policies', ['name' => 'Huawei SSH', 'method' => 'ssh_pull', 'vendor_scope' => 'Huawei', 'platform_scope' => null, 'schedule_time' => '01:00']);
        $this->assertDatabaseMissing('backup_policies', ['name' => 'Huawei OLT SSH']);
        $this->assertDatabaseMissing('backup_policies', ['name' => 'Huawei Switch SSH']);
        $this->assertDatabaseMissing('backup_policies', ['name' => 'Huawei Roteador SSH']);
        $this->assertDatabaseHas('backup_policies', ['name' => 'FTP Geral', 'method' => 'ftp_push', 'vendor_scope' => null, 'platform_scope' => null]);
        $this->assertDatabaseHas('backup_policies', ['name' => 'MikroTik SSH', 'method' => 'ssh_pull', 'schedule_type' => 'daily', 'schedule_time' => '02:00', 'vendor_scope' => 'MikroTik']);
        $this->assertDatabaseHas('backup_policies', ['name' => 'OLT-VSOL', 'method' => 'ssh_pull', 'schedule_type' => 'daily', 'schedule_time' => '02:00', 'vendor_scope' => 'VSOL']);
        $this->assertDatabaseHas('backup_policies', ['name' => 'ZTE OLT SSH', 'method' => 'ssh_pull', 'schedule_type' => 'daily', 'schedule_time' => '01:30', 'vendor_scope' => 'ZTE', 'platform_scope' => 'olt']);
        $this->assertSame(1, BackupPolicy::query()->where('method', 'ftp_push')->count());
        $this->assertDatabaseHas('backup_policies', ['name' => 'FiberHome OLT', 'method' => 'telnet_pull', 'schedule_type' => 'daily', 'schedule_time' => '01:00', 'fiberhome_transfer' => 'ftp', 'vendor_scope' => 'FiberHome', 'platform_scope' => 'olt']);
        $this->assertDatabaseHas('backup_policies', ['name' => 'A10 Backup do Sistema', 'method' => 'a10_system', 'artifact_mode' => 'binary', 'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network', 'is_active' => true]);
        $this->assertSame(7, BackupPolicy::query()->where('is_active', true)->whereNull('archived_at')->where('retention_days', 30)->count());
        $this->assertSame(6, BackupPolicy::query()->where('fiberhome_transfer', 'terminal')->count());

        BackupPolicy::query()->where('name', 'FTP Geral')->update(['name' => 'FTP personalizado']);
        $this->seed();
        $this->assertDatabaseCount('backup_policies', 7);
        $this->assertDatabaseHas('backup_policies', ['name' => 'FTP personalizado']);
    }

    public function test_ftp_general_edit_has_no_vendor_type_method_artifact_or_schedule_fields(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('backup-policies.store'), [
            'name' => 'FTP Geral', 'method' => 'ftp_push', 'retention_days' => 30, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $policy = BackupPolicy::where('name', 'FTP Geral')->firstOrFail();
        $response = $this->get(route('backup-policies.edit', $policy))->assertOk()
            ->assertSee('Defina a retenção dos arquivos recebidos.')
            ->assertDontSee('Nome para identificar a regra. Ex.:')
            ->assertDontSee('Atualize método, artefato, agendamento e retenção.');
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8"?>'.$response->getContent(), LIBXML_NONET);
        $html = new \DOMXPath($document);
        $this->assertSame(1, $html->query('//div[@data-policy-scope-field][@hidden]//select[@name="vendor_scope"][@disabled]')->length);
        $this->assertSame(1, $html->query('//div[@data-policy-platform-field][@hidden]//select[@name="platform_scope"][@disabled]')->length);
        foreach (['method', 'artifact_mode', 'schedule_type'] as $field) {
            $this->assertSame(0, $html->query('//select[@name="'.$field.'"]')->length);
        }
        $this->assertSame('ftp_push', $html->evaluate('string(//input[@name="method"]/@value)'));
        $this->assertSame('config', $html->evaluate('string(//input[@name="artifact_mode"]/@value)'));
        $this->assertSame('manual', $html->evaluate('string(//input[@name="schedule_type"]/@value)'));

        $this->put(route('backup-policies.update', $policy), [
            'name' => 'Recepção FTP', 'method' => 'ftp_push', 'retention_days' => 45, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id, 'name' => 'Recepção FTP',
            'method' => 'ftp_push', 'artifact_mode' => 'config', 'schedule_type' => 'manual',
            'vendor_scope' => null, 'platform_scope' => null, 'retention_days' => 45]);
        $this->put(route('backup-policies.update', $policy), [
            'name' => 'Recepção FTP', 'method' => 'ssh_pull', 'retention_days' => 45, 'is_active' => 1,
        ])->assertSessionHasErrors('method');
        $this->post(route('backup-policies.store'), [
            'name' => 'FTP Huawei', 'method' => 'ftp_push', 'vendor_scope' => 'Huawei',
            'retention_days' => 30, 'is_active' => 1,
        ])->assertSessionHasErrors('vendor_scope');

        $legacy = BackupPolicy::create(['name' => 'FTP antigo', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'vendor_scope' => 'Huawei',
            'retention_days' => 90, 'is_active' => true]);
        $this->put(route('backup-policies.update', $legacy), [
            'name' => 'FTP antigo editado', 'method' => 'ftp_push', 'retention_days' => 90, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Huawei', $legacy->fresh()->vendor_scope);
    }

    public function test_huawei_ssh_policy_uses_one_vendor_rule_for_olt_and_network(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('backup-policies.store'), [
            'name' => 'Huawei SSH', 'method' => 'ssh_pull', 'vendor_scope' => 'Huawei',
            'schedule_type' => 'daily', 'schedule_time' => '01:00', 'retention_days' => 30, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $policy = BackupPolicy::where('name', 'Huawei SSH')->firstOrFail();
        $this->assertNull($policy->platform_scope);
        $this->assertSame('config', $policy->artifact_mode);

        $response = $this->get(route('backup-policies.edit', $policy))->assertOk()
            ->assertSee('Esta política coleta por SSH a configuração dos equipamentos Huawei vinculados')
            ->assertDontSee('OLT Huawei: o Backup Manager acessa a OLT');
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8"?>'.$response->getContent(), LIBXML_NONET);
        $html = new \DOMXPath($document);
        $this->assertSame(1, $html->query('//div[@data-policy-platform-field][@hidden]//select[@name="platform_scope"][@disabled]')->length);
        foreach (['method', 'artifact_mode'] as $field) {
            $this->assertSame(0, $html->query('//select[@name="'.$field.'"]')->length);
        }
        $this->assertSame(1, $html->query('//select[@name="schedule_type"]')->length);

        $site = Site::create(['name' => 'Huawei', 'is_active' => true]);
        foreach (['olt', 'network'] as $platform) {
            $device = Device::create([
                'site_id' => $site->id, 'name' => 'Huawei '.$platform,
                'management_ip' => $platform === 'olt' ? '192.0.2.61' : '192.0.2.62',
                'vendor' => 'Huawei', 'platform' => $platform, 'is_active' => true,
            ]);
            $credential = $this->credential($device);
            $this->post(route('backup-policies.associations.store', $policy), $this->attach($policy, $device, $credential))
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(2, $policy->deviceBackupPolicies()->where('is_active', true)->count());
        $this->get(route('backup-policies.index'))->assertOk()->assertSee('Huawei SSH')
            ->assertDontSee('Uso geral · Equipamentos de rede ou OLTs');
    }

    public function test_huawei_ssh_migration_moves_network_link_and_preserves_old_policy(): void
    {
        $oltPolicy = $this->policy([
            'name' => 'Huawei OLT SSH', 'vendor_scope' => 'Huawei', 'platform_scope' => 'olt',
            'schedule_time' => '01:00',
        ]);
        $networkPolicy = $this->policy([
            'name' => 'Huawei Roteadores e Switches SSH', 'vendor_scope' => 'Huawei',
            'platform_scope' => 'network', 'schedule_time' => '03:00',
        ]);
        $device = $this->device();
        $device->update(['vendor' => 'Huawei', 'platform' => 'network']);
        $credential = $this->credential($device);
        $oldLink = $networkPolicy->deviceBackupPolicies()->create($this->attach($networkPolicy, $device, $credential));

        $migration = require database_path('migrations/2026_12_16_000003_consolidate_huawei_ssh_policy.php');
        $migration->up();

        $this->assertDatabaseHas('backup_policies', [
            'id' => $oltPolicy->id, 'name' => 'Huawei SSH', 'platform_scope' => null,
            'schedule_time' => '01:00', 'is_active' => true,
        ]);
        $this->assertNotNull($networkPolicy->fresh()->archived_at);
        $this->assertNotNull($oldLink->fresh()->archived_at);
        $this->assertDatabaseHas('device_backup_policies', [
            'device_id' => $device->id, 'backup_policy_id' => $oltPolicy->id,
            'credential_id' => $credential->id, 'is_active' => true, 'archived_at' => null,
        ]);
    }

    public function test_zte_ssh_policy_only_accepts_olts(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('backup-policies.store'), [
            'name' => 'ZTE OLT SSH', 'method' => 'ssh_pull', 'vendor_scope' => 'ZTE',
            'schedule_type' => 'daily', 'schedule_time' => '01:00', 'retention_days' => 30, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $policy = BackupPolicy::where('name', 'ZTE OLT SSH')->firstOrFail();
        $this->assertSame('olt', $policy->platform_scope);
        $this->get(route('backup-policies.edit', $policy))->assertOk()
            ->assertSee('Esta política coleta por SSH a configuração das OLTs ZTE vinculadas.');

        $site = Site::create(['name' => 'ZTE', 'is_active' => true]);
        $network = Device::create(['site_id' => $site->id, 'name' => 'Switch ZTE',
            'management_ip' => '192.0.2.71', 'vendor' => 'ZTE', 'platform' => 'network', 'is_active' => true]);
        $olt = Device::create(['site_id' => $site->id, 'name' => 'OLT ZTE',
            'management_ip' => '192.0.2.72', 'vendor' => 'ZTE', 'platform' => 'olt', 'is_active' => true]);
        $this->post(route('backup-policies.associations.store', $policy),
            $this->attach($policy, $network, $this->credential($network)))->assertSessionHasErrors('device_id');
        $this->post(route('backup-policies.associations.store', $policy),
            $this->attach($policy, $olt, $this->credential($olt)))->assertSessionHasNoErrors();
    }

    public function test_existing_zte_ssh_policy_becomes_olt_only_without_changing_schedule(): void
    {
        $policy = $this->policy([
            'name' => 'ZTE SSH', 'vendor_scope' => 'ZTE', 'platform_scope' => null,
            'schedule_type' => 'daily', 'schedule_time' => '02:30',
        ]);

        $migration = require database_path('migrations/2026_12_16_000004_limit_zte_ssh_policy_to_olts.php');
        $migration->up();

        $this->assertDatabaseHas('backup_policies', [
            'id' => $policy->id, 'name' => 'ZTE OLT SSH', 'vendor_scope' => 'ZTE',
            'platform_scope' => 'olt', 'schedule_type' => 'daily', 'schedule_time' => '02:30',
        ]);
    }

    public function test_update_adds_inactive_a10_policy_without_a10_device_or_duplicate(): void
    {
        config()->set('backup.a10_enabled', false);
        $this->policy();
        $migration = require database_path('migrations/2026_12_12_210718_add_default_a10_policy_to_existing_installations.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('backup_policies', 2);
        $this->assertDatabaseHas('backup_policies', [
            'name' => 'A10 TH1040', 'method' => 'a10_system', 'artifact_mode' => 'binary',
            'schedule_type' => 'manual', 'retention_days' => 30,
            'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network', 'is_active' => false,
        ]);
        $this->assertDatabaseCount('device_backup_policies', 0);
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('backup-policies.index'))->assertOk()->assertSee('A10 TH1040');
    }

    public function test_update_adds_general_ftp_policy_without_changing_existing_vendor_policy(): void
    {
        $existing = BackupPolicy::create(['name' => 'Huawei FTP', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 90,
            'vendor_scope' => 'Huawei', 'is_active' => true]);
        $inactive = BackupPolicy::create(['name' => 'Teste FTP geral', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_count' => 1,
            'is_active' => false]);
        $migration = require database_path('migrations/2026_12_16_000001_add_global_ftp_policy_to_existing_installations.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('backup_policies', 3);
        $this->assertDatabaseHas('backup_policies', ['name' => 'FTP Geral', 'method' => 'ftp_push',
            'vendor_scope' => null, 'platform_scope' => null, 'retention_days' => 30]);
        $this->assertSame(90, $existing->fresh()->retention_days);
        $this->assertFalse($inactive->fresh()->is_active);
    }

    public function test_update_moves_matching_ftp_links_and_preserves_history_and_exceptions(): void
    {
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $huawei = Device::create(['site_id' => $site->id, 'name' => 'Huawei', 'management_ip' => '192.0.2.10',
            'vendor' => 'Huawei', 'platform' => 'network', 'is_active' => true]);
        $mikrotik = Device::create(['site_id' => $site->id, 'name' => 'MikroTik', 'management_ip' => '192.0.2.11',
            'vendor' => 'MikroTik', 'platform' => 'network', 'is_active' => true]);
        $custom = Device::create(['site_id' => $site->id, 'name' => 'Custom', 'management_ip' => '192.0.2.12',
            'vendor' => 'Acme', 'platform' => 'network', 'is_active' => true]);
        $fiberhome = Device::create(['site_id' => $site->id, 'name' => 'FiberHome', 'management_ip' => '192.0.2.13',
            'vendor' => 'FiberHome', 'platform' => 'olt', 'is_active' => true]);
        $huaweiPolicy = BackupPolicy::create(['name' => 'Huawei FTP', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 30,
            'vendor_scope' => 'Huawei', 'notes' => 'Configure o envio no equipamento.', 'is_active' => true]);
        $mikrotikPolicy = BackupPolicy::create(['name' => 'MikroTik FTP', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 30,
            'vendor_scope' => 'MikroTik', 'is_active' => true]);
        $customPolicy = BackupPolicy::create(['name' => 'Acme FTP 90 dias', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 90,
            'vendor_scope' => 'Acme', 'is_active' => true]);
        $fiberhomePolicy = BackupPolicy::create(['name' => 'FiberHome FTP antigo', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 30,
            'vendor_scope' => 'FiberHome', 'platform_scope' => 'olt', 'is_active' => true]);
        $unusedPolicy = BackupPolicy::create(['name' => 'ZTE FTP', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 30,
            'vendor_scope' => 'ZTE', 'platform_scope' => 'olt',
            'notes' => 'Aguardando homologação.', 'is_active' => true]);
        $huaweiLink = DeviceBackupPolicy::create(['device_id' => $huawei->id,
            'backup_policy_id' => $huaweiPolicy->id, 'is_active' => true]);
        $mikrotikLink = DeviceBackupPolicy::create(['device_id' => $mikrotik->id,
            'backup_policy_id' => $mikrotikPolicy->id, 'is_active' => true]);
        $customLink = DeviceBackupPolicy::create(['device_id' => $custom->id,
            'backup_policy_id' => $customPolicy->id, 'is_active' => true]);
        $fiberhomeLink = DeviceBackupPolicy::create(['device_id' => $fiberhome->id,
            'backup_policy_id' => $fiberhomePolicy->id, 'is_active' => true]);
        $history = BackupExecution::create(['device_backup_policy_id' => $huaweiLink->id,
            'backup_policy_id' => $huaweiPolicy->id, 'device_id' => $huawei->id,
            'origin' => 'ftp_received', 'status' => 'succeeded']);
        $running = BackupExecution::create(['device_backup_policy_id' => $mikrotikLink->id,
            'backup_policy_id' => $mikrotikPolicy->id, 'device_id' => $mikrotik->id,
            'origin' => 'ftp_received', 'status' => 'running']);

        $create = require database_path('migrations/2026_12_16_000001_add_global_ftp_policy_to_existing_installations.php');
        $migrate = require database_path('migrations/2026_12_16_000002_migrate_vendor_ftp_links_to_global_policy.php');
        $create->up();
        $migrate->up();
        $migrate->up();
        $global = BackupPolicy::where('name', 'FTP Geral')->firstOrFail();

        $this->assertDatabaseHas('device_backup_policies', ['device_id' => $huawei->id,
            'backup_policy_id' => $global->id, 'is_active' => true]);
        $this->assertNotNull($huaweiLink->fresh()->archived_at);
        $this->assertSame($huaweiLink->id, $history->fresh()->device_backup_policy_id);
        $this->assertSame($huaweiPolicy->id, $history->fresh()->backup_policy_id);
        $this->assertNotNull($huaweiPolicy->fresh()->archived_at);
        $this->assertSame('Configure o envio no equipamento.', $huaweiPolicy->fresh()->notes);
        $this->assertNotNull($unusedPolicy->fresh()->archived_at);
        $this->assertSame('Aguardando homologação.', $unusedPolicy->fresh()->notes);
        $this->assertNull($mikrotikPolicy->fresh()->archived_at);
        $this->assertNull($mikrotikLink->fresh()->archived_at);
        $this->assertSame('running', $running->fresh()->status);
        $this->assertNull($customLink->fresh()->archived_at);
        $this->assertSame(90, $customPolicy->fresh()->retention_days);
        $this->assertNull($fiberhomeLink->fresh()->archived_at);
        $this->assertDatabaseCount('device_backup_policies', 5);
    }

    public function test_default_a10_policy_is_active_when_integration_is_enabled(): void
    {
        config()->set('backup.a10_enabled', true);
        $this->seed();

        $this->assertDatabaseHas('backup_policies', [
            'name' => 'A10 Backup do Sistema', 'method' => 'a10_system', 'is_active' => true,
        ]);
    }

    public function test_update_activates_only_the_unlinked_default_a10_policy(): void
    {
        config()->set('backup.a10_enabled', false);
        $stock = $this->policy([
            'name' => 'A10 Backup Completo', 'method' => 'a10_system', 'artifact_mode' => 'binary',
            'schedule_type' => 'manual', 'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network',
            'is_active' => false,
        ]);
        $custom = $this->policy([
            'name' => 'A10 personalizado', 'method' => 'a10_system', 'artifact_mode' => 'binary',
            'schedule_type' => 'manual', 'is_active' => false,
        ]);
        $migration = require database_path('migrations/2026_12_12_230000_activate_default_a10_policy.php');
        $migration->up();
        $migration->up();

        $this->assertTrue($stock->fresh()->is_active);
        $this->assertFalse($custom->fresh()->is_active);
        $this->assertDatabaseCount('device_backup_policies', 0);
    }

    public function test_update_renames_only_the_stock_a10_policy(): void
    {
        $stock = $this->policy([
            'name' => 'A10 TH1040', 'method' => 'a10_system', 'artifact_mode' => 'binary',
            'schedule_type' => 'manual', 'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network',
        ]);
        $custom = $this->policy([
            'name' => 'A10 personalizado', 'method' => 'a10_system', 'artifact_mode' => 'binary',
            'schedule_type' => 'manual', 'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network',
        ]);
        $migration = require database_path('migrations/2026_12_12_220000_rename_default_a10_policy.php');
        $migration->up();
        $migration->up();

        $this->assertSame('A10 Backup Completo', $stock->fresh()->name);
        $this->assertSame('A10 personalizado', $custom->fresh()->name);
        $this->assertDatabaseCount('backup_policies', 2);
    }

    public function test_policy_name_update_preserves_methods_and_custom_names(): void
    {
        $fiberhome = $this->policy([
            'name' => 'FiberHome OLT Telnet', 'method' => 'telnet_pull',
            'vendor_scope' => 'FiberHome', 'platform_scope' => 'olt',
        ]);
        $a10 = $this->policy([
            'name' => 'A10 Backup Completo', 'method' => 'a10_system',
            'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network',
        ]);
        $custom = $this->policy([
            'name' => 'A10 personalizado', 'method' => 'a10_system',
            'vendor_scope' => 'A10 Networks', 'platform_scope' => 'network',
        ]);

        $migration = require database_path('migrations/2026_12_16_000006_rename_fiberhome_and_a10_policies.php');
        $migration->up();
        $migration->up();

        $this->assertSame('FiberHome OLT', $fiberhome->fresh()->name);
        $this->assertSame('telnet_pull', $fiberhome->fresh()->method);
        $this->assertSame('A10 Backup do Sistema', $a10->fresh()->name);
        $this->assertSame('a10_system', $a10->fresh()->method);
        $this->assertSame('A10 personalizado', $custom->fresh()->name);
    }

    public function test_update_preserves_existing_a10_policy_and_association(): void
    {
        config()->set('backup.a10_enabled', false);
        $policy = $this->policy([
            'name' => 'A10 personalizado', 'method' => 'a10_system', 'artifact_mode' => 'binary',
            'schedule_type' => 'manual', 'is_active' => true,
        ]);
        $device = $this->device();
        $device->update(['vendor' => 'A10 Networks', 'platform' => 'network']);
        $credential = $this->credential($device);
        $association = $policy->deviceBackupPolicies()->create([
            'device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => true,
        ]);

        $migration = require database_path('migrations/2026_12_12_210718_add_default_a10_policy_to_existing_installations.php');
        $migration->up();

        $this->assertDatabaseCount('backup_policies', 1);
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id, 'name' => 'A10 personalizado', 'is_active' => true]);
        $this->assertDatabaseHas('device_backup_policies', ['id' => $association->id, 'backup_policy_id' => $policy->id, 'is_active' => true]);
    }

    private function policy(array $changes = []): BackupPolicy
    {
        return BackupPolicy::create($this->payload($changes));
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'name' => 'MikroTik Diário', 'method' => 'ssh_pull', 'artifact_mode' => 'config',
            'schedule_type' => 'daily', 'schedule_time' => '03:00', 'schedule_weekday' => null,
            'retention_days' => 30, 'retention_count' => null, 'notes' => null, 'is_active' => '1',
        ], $changes);
    }

    private function device(string $ip = '192.0.2.10'): Device
    {
        $site = Site::firstOrCreate(['name' => 'POP Teste'], ['is_active' => true]);

        return Device::create([
            'site_id' => $site->id, 'name' => 'Equipamento '.$ip,
            'management_ip' => $ip, 'vendor' => 'Generic', 'is_active' => true,
        ]);
    }

    private function credential(Device $device, string $type = 'ssh'): Credential
    {
        $credential = new Credential([
            'device_id' => $device->id, 'name' => 'Acesso '.$type,
            'type' => $type, 'username' => 'operador', 'port' => 2222, 'is_active' => true,
        ]);
        $credential->secret = 'segredo-confidencial-123';
        $credential->save();

        return $credential;
    }

    private function attach(BackupPolicy $policy, Device $device, Credential $credential): array
    {
        return ['device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => '1'];
    }

    public function test_guest_cannot_access_policy_routes(): void
    {
        $policy = $this->policy();
        $device = $this->device();
        $credential = $this->credential($device);

        $this->get('/backup-policies')->assertRedirect('/login');
        $this->get('/backup-policies/create')->assertRedirect('/login');
        $this->get("/backup-policies/{$policy->id}/edit")->assertRedirect('/login');
        $this->post('/backup-policies', $this->payload())->assertRedirect('/login');
        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $device, $credential))->assertRedirect('/login');
    }

    public function test_new_policy_form_starts_blank_without_preset(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        config()->set('backup.a10_enabled', true);

        foreach (['/backup-policies/create', '/backup-policies'] as $url) {
            $response = $this->get($url)->assertOk()
                ->assertDontSee('Modelo pré-definido')
                ->assertDontSee('<option value="a10_system"', false);
            $document = new \DOMDocument;
            @$document->loadHTML('<?xml encoding="UTF-8"?>'.$response->getContent(), LIBXML_NONET);
            $html = new \DOMXPath($document);

            foreach (['name', 'schedule_time', 'retention_days', 'retention_count'] as $field) {
                $this->assertSame('', $html->evaluate('string(//input[@name="'.$field.'"]/@value)'));
            }
            foreach (['method', 'artifact_mode', 'schedule_type'] as $field) {
                $this->assertSame(1, $html->query('//select[@name="'.$field.'"]/option[@value=""][@selected]')->length);
            }
        }
    }

    public function test_authenticated_user_can_view_create_edit_and_delete_unassigned_policy(): void
    {
        // Destroy is admin-only (backup_policies.delete) since ADMIN-3.
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/backup-policies')->assertOk()->assertSee('Políticas de Backup');

        $this->post('/backup-policies', $this->payload())
            ->assertRedirect();
        $policy = BackupPolicy::firstOrFail();
        $this->get(route('backup-policies.edit', $policy))->assertOk()
            ->assertDontSee('<option value="a10_system"', false);
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id, 'name' => 'MikroTik Diário']);

        $this->put("/backup-policies/{$policy->id}", $this->payload(['name' => 'MikroTik Semanal', 'schedule_type' => 'weekly', 'schedule_weekday' => 2]))
            ->assertRedirect(route('backup-policies.index'));
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id, 'name' => 'MikroTik Semanal', 'schedule_weekday' => 2]);

        $this->delete("/backup-policies/{$policy->id}")->assertRedirect(route('backup-policies.index'));
        $this->assertDatabaseMissing('backup_policies', ['id' => $policy->id]);
    }

    public function test_every_15_days_requires_date_and_time_and_clears_date_when_changed_to_weekly(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get('/backup-policies/create')->assertOk()->assertSee('A cada 15 dias')->assertSee('name="schedule_start_date"', false);

        $this->post('/backup-policies', $this->payload([
            'schedule_type' => 'every_15_days', 'schedule_start_date' => null,
        ]))->assertSessionHasErrors('schedule_start_date');
        $this->post('/backup-policies', $this->payload([
            'schedule_type' => 'every_15_days', 'schedule_time' => null, 'schedule_start_date' => '2026-12-12',
        ]))->assertSessionHasErrors('schedule_time');
        $this->post('/backup-policies', $this->payload([
            'schedule_type' => 'every_15_days', 'schedule_start_date' => '2026-12-12',
        ]))->assertRedirect();
        $policy = BackupPolicy::firstOrFail();
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id, 'schedule_start_date' => '2026-12-12']);
        $this->get('/backup-policies')->assertSee('A cada 15 dias')->assertSee('Desde 12/12/2026')->assertSee('03:00');

        $this->put("/backup-policies/{$policy->id}", $this->payload([
            'schedule_type' => 'weekly', 'schedule_weekday' => 2, 'schedule_start_date' => '2026-12-12',
        ]))->assertRedirect();
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id, 'schedule_start_date' => null]);
    }

    public function test_a10_policy_can_be_active_in_catalog_but_association_requires_enabled_integration(): void
    {
        config()->set('backup.a10_enabled', false);
        $this->actingAs(User::factory()->admin()->create());
        $payload = $this->payload(['name' => 'A10 system', 'method' => 'a10_system', 'artifact_mode' => 'binary']);
        $this->post('/backup-policies', $payload)->assertRedirect();
        $policy = BackupPolicy::firstOrFail();
        $this->assertTrue($policy->is_active);
        $this->get(route('backup-policies.edit', $policy))->assertOk()
            ->assertSee('<option value="a10_system" selected', false);
        $device = $this->device();
        $credential = $this->credential($device);
        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $device, $credential))
            ->assertSessionHasErrors('device_id');
        $device->update(['vendor' => 'A10 Networks', 'platform' => 'network', 'a10_transfer_interface' => 'management']);
        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $device, $credential))
            ->assertSessionHasErrors('device_id');
        config()->set('backup.a10_enabled', true);
        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $device, $credential))
            ->assertRedirect();
        $this->assertDatabaseHas('device_backup_policies', ['device_id' => $device->id, 'backup_policy_id' => $policy->id]);
        $this->get('/backup-policies')->assertOk()->assertSee('Backup completo A10');
    }

    public function test_ssh_policy_rejects_binary_artifact_before_vsol_can_use_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $payload = $this->payload(['name' => 'VSOL SSH', 'artifact_mode' => 'binary']);

        $this->post('/backup-policies', $payload)->assertSessionHasErrors('artifact_mode');
        $this->assertDatabaseCount('backup_policies', 0);

        $policy = $this->policy(['name' => 'VSOL SSH existente']);
        $this->put(route('backup-policies.update', $policy), $payload)->assertSessionHasErrors('artifact_mode');
        $this->assertSame('config', $policy->fresh()->artifact_mode);
    }

    public function test_ftp_policy_with_historical_vsol_association_can_be_renamed_without_changing_method(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $device = $this->device();
        $device->update(['vendor' => 'VSOL', 'platform' => 'olt']);
        $policy = $this->policy(['name' => 'Huawei FTP Manual', 'method' => 'ftp_push', 'schedule_type' => 'manual', 'schedule_time' => null]);
        $policy->deviceBackupPolicies()->create(['device_id' => $device->id, 'credential_id' => null, 'is_active' => false]);

        $this->put(route('backup-policies.update', $policy), $this->payload([
            'name' => 'Huawei FTP', 'method' => 'ftp_push', 'schedule_type' => 'manual', 'schedule_time' => null,
        ]))->assertRedirect(route('backup-policies.index'));

        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id, 'name' => 'Huawei FTP']);
        $this->get(route('backup-policies.edit', $policy))->assertOk()->assertSee('Dia da semana (somente semanal)');
    }

    public function test_policy_is_reused_and_associated_policy_cannot_be_removed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $policy = $this->policy();
        $first = $this->device();
        $second = $this->device('192.0.2.11');
        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $first, $this->credential($first)))
            ->assertRedirect(route('backup-policies.edit', $policy));
        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $second, $this->credential($second)))
            ->assertRedirect(route('backup-policies.edit', $policy));

        $this->assertDatabaseCount('device_backup_policies', 2);
        $this->assertSame(2, $policy->deviceBackupPolicies()->count());
        $this->get('/backup-policies')->assertSee('MikroTik Diário')->assertSee('2');
        $this->delete("/backup-policies/{$policy->id}")
            ->assertRedirect(route('backup-policies.index'))->assertSessionHas('warning');
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id]);
    }

    public function test_device_actions_manage_policy_association_and_return_to_the_device(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy();
        $device = $this->device();
        $credential = $this->credential($device);
        $returnUrl = route('devices.index');

        $this->get(route('devices.index'))->assertOk()
            ->assertSee('data-open-device-policy="'.$device->id.'"', false)
            ->assertSee('id="device-policy-'.$device->id.'"', false)
            ->assertSee($policy->name)
            ->assertSee($credential->name);
        $this->get(route('backup-policies.edit', $policy))->assertOk()
            ->assertSee('Equipamentos → Ações → Política de backup')
            ->assertDontSee('Associar equipamento');

        $this->post(route('backup-policies.associations.store', $policy), $this->attach($policy, $device, $credential) + ['return_to' => 'devices'])
            ->assertRedirect($returnUrl.'#device-policy-'.$device->id)
            ->assertSessionHas('policy_device_id', $device->id)
            ->assertSessionHas('success', "Política {$policy->name} associada ao equipamento {$device->name}.");
        $association = $policy->deviceBackupPolicies()->firstOrFail();
        $this->policy(['name' => 'Outra política SSH']);
        $this->get(route('devices.index'))->assertOk()->assertSee('Políticas vinculadas')->assertSee('Desativar')
            ->assertSee('Testar backup SSH')
            ->assertDontSee('Adicionar outra política');

        $this->patch(route('backup-policies.associations.update', [$policy, $association]), ['is_active' => '0', 'return_to' => 'devices'])
            ->assertRedirect($returnUrl.'#device-policy-'.$device->id)
            ->assertSessionHas('policy_device_id', $device->id)
            ->assertSessionHas('success', "Política {$policy->name} desativada para o equipamento.");
        $this->assertDatabaseHas('device_backup_policies', ['id' => $association->id, 'is_active' => false]);

        $this->patch(route('backup-policies.associations.update', [$policy, $association]), ['is_active' => '1', 'return_to' => 'devices'])
            ->assertRedirect($returnUrl.'#device-policy-'.$device->id)
            ->assertSessionHas('policy_device_id', $device->id)
            ->assertSessionHas('success', "Política {$policy->name} ativada para o equipamento.");
        $this->get($returnUrl)->assertOk()->assertSee('Política '.$policy->name.' ativada para o equipamento.');
        $this->assertDatabaseHas('device_backup_policies', ['id' => $association->id, 'is_active' => true]);

        $this->delete(route('backup-policies.associations.destroy', [$policy, $association]), ['return_to' => 'devices'])
            ->assertRedirect($returnUrl.'#device-policy-'.$device->id)
            ->assertSessionHas('success', "Política {$policy->name} removida do equipamento.");
        $this->assertDatabaseMissing('device_backup_policies', ['id' => $association->id]);
    }

    public function test_removing_a_policy_with_history_hides_its_link_and_preserves_executions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $policy = $this->policy(['name' => 'Teste de integração']);
        $device = $this->device();
        $credential = $this->credential($device);
        $association = $policy->deviceBackupPolicies()->create([
            'device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => false,
        ]);
        $execution = BackupExecution::create([
            'device_backup_policy_id' => $association->id, 'backup_policy_id' => $policy->id,
            'device_id' => $device->id, 'credential_id' => $credential->id,
            'origin' => 'manual', 'status' => 'succeeded', 'attempt' => 1,
        ]);

        $this->get(route('devices.index'))->assertOk()->assertSee('Teste de integração')->assertSee('Remover');
        $this->delete(route('backup-policies.associations.destroy', [$policy, $association]), ['return_to' => 'devices'])
            ->assertRedirect(route('devices.index').'#device-policy-'.$device->id)
            ->assertSessionHas('success', "Política {$policy->name} removida do equipamento; histórico preservado.");

        $this->assertNotNull($association->fresh()->archived_at);
        $this->assertFalse($association->fresh()->is_active);
        $this->assertDatabaseHas('backup_executions', ['id' => $execution->id, 'device_backup_policy_id' => $association->id]);
        $this->get(route('devices.index'))->assertOk()->assertDontSee('>Teste de integração</strong>', false);
        $this->patch(route('backup-policies.associations.update', [$policy, $association]), ['is_active' => 1])->assertNotFound();

        $this->get(route('backup-policies.index'))->assertOk()
            ->assertSee('Teste de integração')
            ->assertSee('data-label="Equipamentos">0</td>', false);
        $this->delete(route('backup-policies.destroy', $policy))
            ->assertRedirect(route('backup-policies.index'))
            ->assertSessionHas('success', 'Política removida do catálogo; histórico preservado.');
        $this->assertNotNull($policy->fresh()->archived_at);
        $this->assertDatabaseHas('backup_executions', ['id' => $execution->id, 'backup_policy_id' => $policy->id]);
        $this->get(route('backup-policies.index'))->assertOk()->assertDontSee('Teste de integração');
    }

    public function test_device_policy_modal_filters_out_incompatible_ftp_policies(): void
    {
        $this->actingAs(User::factory()->create());
        $device = $this->device();
        $this->credential($device);
        $sshPolicy = $this->policy();
        $ftpPolicy = $this->policy(['name' => 'Huawei FTP', 'method' => 'ftp_push', 'schedule_type' => 'manual', 'schedule_time' => null]);

        $this->get(route('devices.index'))->assertOk()
            ->assertSee('value="'.$sshPolicy->id.'" data-method="ssh_pull"', false)
            ->assertDontSee('value="'.$ftpPolicy->id.'" data-method="ftp_push"', false);
    }

    public function test_policy_choices_and_association_require_matching_vendor_and_platform(): void
    {
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $huaweiOlt = Device::create(['site_id' => $site->id, 'name' => 'OLT Huawei', 'management_ip' => '192.0.2.31', 'vendor' => 'Huawei', 'platform' => 'olt', 'is_active' => true]);
        $zteOlt = Device::create(['site_id' => $site->id, 'name' => 'OLT ZTE', 'management_ip' => '192.0.2.32', 'vendor' => 'ZTE', 'platform' => 'olt', 'is_active' => true]);
        $huaweiNetwork = Device::create(['site_id' => $site->id, 'name' => 'Router Huawei', 'management_ip' => '192.0.2.33', 'vendor' => 'Huawei', 'platform' => 'network', 'is_active' => true]);
        $huaweiCredential = $this->credential($huaweiOlt);
        $this->credential($zteOlt);
        $this->credential($huaweiNetwork);
        $huaweiOltPolicy = $this->policy(['name' => 'Huawei OLT SSH', 'vendor_scope' => 'Huawei', 'platform_scope' => 'olt']);
        $huaweiNetworkPolicy = $this->policy(['name' => 'Huawei Roteadores e Switches SSH', 'vendor_scope' => 'Huawei', 'platform_scope' => 'network']);
        $zteOltPolicy = $this->policy(['name' => 'ZTE SSH', 'vendor_scope' => 'ZTE', 'platform_scope' => 'olt']);
        $this->actingAs(User::factory()->admin()->create());

        $document = new \DOMDocument;
        @$document->loadHTML($this->get(route('devices.index'))->assertOk()->getContent());
        $xpath = new \DOMXPath($document);
        $policyIds = static fn (Device $device): array => array_map(
            static fn (\DOMNode $node): int => (int) $node->attributes->getNamedItem('value')->nodeValue,
            iterator_to_array($xpath->query('//select[@id="device-policy-select-'.$device->id.'"]/option[@data-method]'))
        );
        $this->assertSame([$huaweiOltPolicy->id], $policyIds($huaweiOlt));
        $this->assertSame([$zteOltPolicy->id], $policyIds($zteOlt));
        $this->assertSame([$huaweiNetworkPolicy->id], $policyIds($huaweiNetwork));

        $this->post(route('backup-policies.associations.store', $huaweiNetworkPolicy), $this->attach($huaweiNetworkPolicy, $huaweiOlt, $huaweiCredential))
            ->assertSessionHasErrors('device_id');
        $this->post(route('backup-policies.associations.store', $zteOltPolicy), $this->attach($zteOltPolicy, $huaweiOlt, $huaweiCredential))
            ->assertSessionHasErrors('device_id');
        $this->post(route('backup-policies.associations.store', $huaweiOltPolicy), $this->attach($huaweiOltPolicy, $huaweiOlt, $huaweiCredential))
            ->assertSessionHasNoErrors();
        $this->put(route('backup-policies.update', $huaweiOltPolicy), $this->payload([
            'name' => 'Huawei OLT SSH', 'vendor_scope' => 'ZTE',
        ]))->assertSessionHasErrors('vendor_scope');
    }

    public function test_policy_edit_uses_the_create_modal_layout_and_preserves_the_list_page(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy(['name' => 'MikroTik Produção', 'schedule_time' => '01:30']);

        $this->get(route('backup-policies.edit', [$policy, 'page' => 2]))->assertOk()
            ->assertSee('class="modal form-create-modal policy-form-dialog" id="policy-edit-dialog"', false)
            ->assertSee('name="name" type="text" maxlength="255" value="MikroTik Produção"', false)
            ->assertSee('name="schedule_time" type="time" value="01:30"', false)
            ->assertSee('data-close-policy-edit', false)
            ->assertSee('name="return_page" value="2"', false);

        $this->put(route('backup-policies.update', $policy), $this->payload([
            'name' => 'MikroTik Produção', 'schedule_time' => '01:30', 'return_page' => 2,
        ]))->assertRedirect(route('backup-policies.index', ['page' => 2]));
    }

    public function test_schedule_change_is_tracked_without_resetting_on_name_edit(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $policy = $this->policy(['name' => 'Huawei SSH', 'vendor_scope' => 'Huawei']);

        $this->put(route('backup-policies.update', $policy), $this->payload([
            'name' => 'Huawei SSH atualizado', 'vendor_scope' => 'Huawei',
        ]))->assertSessionHasNoErrors();
        $this->assertNull($policy->fresh()->schedule_changed_at);

        $this->put(route('backup-policies.update', $policy), $this->payload([
            'name' => 'Huawei SSH atualizado', 'vendor_scope' => 'Huawei', 'schedule_time' => '01:00',
        ]))->assertSessionHasNoErrors();
        $this->assertNotNull($policy->fresh()->schedule_changed_at);
    }

    public function test_duplicate_association_and_foreign_credential_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy();
        $first = $this->device();
        $second = $this->device('192.0.2.11');
        $credential = $this->credential($first);
        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $first, $credential));

        $this->from(route('backup-policies.edit', $policy))
            ->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $first, $credential))
            ->assertSessionHasErrors('device_id');
        $this->from(route('backup-policies.edit', $policy))
            ->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $second, $credential))
            ->assertSessionHasErrors('credential_id');
        $this->assertDatabaseCount('device_backup_policies', 1);
    }

    public function test_only_one_policy_of_each_method_can_be_active_for_a_device(): void
    {
        $this->actingAs(User::factory()->create());
        $device = $this->device();
        $credential = $this->credential($device);
        $first = $this->policy(['name' => 'SSH principal']);
        $second = $this->policy(['name' => 'SSH alternativo']);

        $this->post(route('backup-policies.associations.store', $first), $this->attach($first, $device, $credential))
            ->assertSessionHasNoErrors();
        $this->post(route('backup-policies.associations.store', $second), $this->attach($second, $device, $credential))
            ->assertSessionHasErrors('is_active');
        $this->assertDatabaseCount('device_backup_policies', 1);

        $this->post(route('backup-policies.associations.store', $second), [
            'device_id' => $device->id, 'credential_id' => $credential->id, 'is_active' => '0',
        ])->assertSessionHasNoErrors();
        $alternative = $second->deviceBackupPolicies()->firstOrFail();
        $this->patch(route('backup-policies.associations.update', [$second, $alternative]), ['is_active' => '1'])
            ->assertSessionHasErrors('is_active');
        $this->assertDatabaseHas('device_backup_policies', ['id' => $alternative->id, 'is_active' => false]);

        $original = $first->deviceBackupPolicies()->firstOrFail();
        $this->patch(route('backup-policies.associations.update', [$first, $original]), ['is_active' => '0'])
            ->assertSessionHasNoErrors();
        $this->patch(route('backup-policies.associations.update', [$second, $alternative]), ['is_active' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('device_backup_policies', ['id' => $alternative->id, 'is_active' => true]);
    }

    public function test_reactivating_a_global_policy_cannot_create_a_duplicate_method(): void
    {
        $this->actingAs(User::factory()->create());
        $device = $this->device();
        $credential = $this->credential($device);
        $active = $this->policy(['name' => 'SSH ativo']);
        $inactive = $this->policy(['name' => 'SSH global inativo', 'is_active' => false]);
        $active->deviceBackupPolicies()->create($this->attach($active, $device, $credential));
        $inactive->deviceBackupPolicies()->create($this->attach($inactive, $device, $credential));

        $this->put(route('backup-policies.update', $inactive), $this->payload([
            'name' => $inactive->name, 'is_active' => '1',
        ]))->assertSessionHasErrors('method');
        $this->assertFalse($inactive->fresh()->is_active);
    }

    public function test_ssh_and_ftp_can_coexist_during_a_huawei_router_migration(): void
    {
        $this->actingAs(User::factory()->create());
        $device = $this->device();
        $device->update(['vendor' => 'Huawei', 'platform' => 'network']);
        $sshPolicy = $this->policy(['name' => 'Huawei SSH']);
        $ftpPolicy = $this->policy([
            'name' => 'Huawei FTP', 'method' => 'ftp_push', 'schedule_type' => 'manual', 'schedule_time' => null,
        ]);
        $ftp = new FtpAccount([
            'device_id' => $device->id, 'account_uuid' => (string) Str::uuid(),
            'purpose' => 'backup', 'home_layout' => 'account', 'username' => 'router-ftp', 'is_active' => true,
        ]);
        $ftp->secret = 'test-password-only';
        $ftp->save();

        $this->post(route('backup-policies.associations.store', $sshPolicy),
            $this->attach($sshPolicy, $device, $this->credential($device)))->assertSessionHasNoErrors();
        $this->post(route('backup-policies.associations.store', $ftpPolicy), [
            'device_id' => $device->id, 'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $device->deviceBackupPolicies()->where('is_active', true)->count());
    }

    public function test_credential_type_is_checked_for_both_methods(): void
    {
        $this->actingAs(User::factory()->create());
        $device = $this->device();
        $ssh = $this->credential($device, 'ssh');
        $ftp = $this->credential($device, 'ftp');
        $sshPolicy = $this->policy();
        $ftpPolicy = $this->policy(['name' => 'FTP Manual', 'method' => 'ftp_push', 'schedule_type' => 'manual', 'schedule_time' => null]);

        $this->post("/backup-policies/{$sshPolicy->id}/associations", $this->attach($sshPolicy, $device, $ftp))
            ->assertSessionHasErrors('credential_id');
        $this->post("/backup-policies/{$ftpPolicy->id}/associations", $this->attach($ftpPolicy, $device, $ssh))
            ->assertSessionHasErrors('credential_id');
        $this->post("/backup-policies/{$sshPolicy->id}/associations", $this->attach($sshPolicy, $device, $ssh))
            ->assertSessionHasNoErrors();
        $this->post("/backup-policies/{$ftpPolicy->id}/associations", $this->attach($ftpPolicy, $device, $ftp))
            ->assertSessionHasErrors('credential_id');
        $this->assertDatabaseCount('device_backup_policies', 1);
    }

    public function test_inactive_device_cannot_receive_new_association(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy();
        $device = $this->device();
        $credential = $this->credential($device);
        $device->update(['is_active' => false]);

        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $device, $credential))
            ->assertSessionHasErrors('device_id');
        $this->assertDatabaseCount('device_backup_policies', 0);
    }

    public function test_inactive_credential_cannot_receive_new_association(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy();
        $device = $this->device();
        $credential = $this->credential($device);
        $credential->update(['is_active' => false]);

        $this->post("/backup-policies/{$policy->id}/associations", $this->attach($policy, $device, $credential))
            ->assertSessionHasErrors('credential_id');
        $this->assertDatabaseCount('device_backup_policies', 0);
    }

    public function test_existing_association_is_preserved_when_device_becomes_inactive(): void
    {
        $policy = $this->policy();
        $device = $this->device();
        $credential = $this->credential($device);
        $association = $policy->deviceBackupPolicies()->create($this->attach($policy, $device, $credential));

        $device->update(['is_active' => false]);

        $this->assertDatabaseHas('device_backup_policies', [
            'id' => $association->id,
            'device_id' => $device->id,
            'credential_id' => $credential->id,
            'is_active' => true,
        ]);
    }

    public function test_existing_association_is_preserved_when_credential_becomes_inactive(): void
    {
        $policy = $this->policy();
        $device = $this->device();
        $credential = $this->credential($device);
        $association = $policy->deviceBackupPolicies()->create($this->attach($policy, $device, $credential));

        $credential->update(['is_active' => false]);

        $this->assertDatabaseHas('device_backup_policies', [
            'id' => $association->id,
            'device_id' => $device->id,
            'credential_id' => $credential->id,
            'is_active' => true,
        ]);
    }

    public function test_credential_type_matches_supported_methods(): void
    {
        $this->assertSame('ssh', (new BackupPolicy(['method' => 'ssh_pull']))->credentialType());
        $this->assertSame('none', (new BackupPolicy(['method' => 'ftp_push']))->credentialType());
    }

    public function test_credential_type_rejects_unexpected_method(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Método de backup inválido.');

        (new BackupPolicy(['method' => 'unexpected']))->credentialType();
    }

    public function test_policy_pages_only_show_credential_metadata(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy();
        $device = $this->device();
        $ssh = $this->credential($device);
        $ftp = $this->credential($device, 'ftp');
        $policy->deviceBackupPolicies()->create($this->attach($policy, $device, $ssh));
        $encrypted = DB::table('credentials')->where('id', $ssh->id)->value('secret');

        $this->get("/backup-policies/{$policy->id}/edit")
            ->assertOk()->assertSee('Acesso ssh')->assertSee('operador')
            ->assertDontSee('Acesso ftp')->assertDontSee('2222')
            ->assertDontSee('segredo-confidencial-123')->assertDontSee($encrypted);
        $this->get('/backup-policies')->assertOk()
            ->assertDontSee('2222')->assertDontSee('segredo-confidencial-123')->assertDontSee($encrypted);
    }

    public function test_device_and_credential_in_use_cannot_be_removed_or_moved(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $policy = $this->policy();
        $device = $this->device();
        $other = $this->device('192.0.2.11');
        $credential = $this->credential($device);
        $policy->deviceBackupPolicies()->create($this->attach($policy, $device, $credential));

        $this->delete("/devices/{$device->id}")->assertSessionHas('warning');
        $this->delete("/credentials/{$credential->id}")->assertSessionHas('warning');
        $this->put("/credentials/{$credential->id}", [
            'device_id' => $other->id, 'name' => $credential->name, 'type' => 'ftp',
            'username' => $credential->username, 'is_active' => '1',
        ])->assertSessionHasErrors('type')->assertSessionMissing('_old_input.secret');
        $this->assertDatabaseHas('devices', ['id' => $device->id]);
        $this->assertDatabaseHas('credentials', ['id' => $credential->id, 'device_id' => $device->id, 'type' => 'ssh']);
    }

    public function test_association_can_be_disabled_and_removed(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy();
        $device = $this->device();
        $association = $policy->deviceBackupPolicies()->create($this->attach($policy, $device, $this->credential($device)));

        $this->patch("/backup-policies/{$policy->id}/associations/{$association->id}", ['is_active' => '0'])
            ->assertRedirect(route('backup-policies.edit', $policy));
        $this->assertDatabaseHas('device_backup_policies', ['id' => $association->id, 'is_active' => false]);
        $this->delete("/backup-policies/{$policy->id}/associations/{$association->id}")
            ->assertRedirect(route('backup-policies.edit', $policy));
        $this->assertDatabaseMissing('device_backup_policies', ['id' => $association->id]);
    }

    public function test_weekly_schedule_requires_valid_weekday_and_manual_allows_null_time(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([null, 0, 8] as $day) {
            $this->post('/backup-policies', $this->payload(['schedule_type' => 'weekly', 'schedule_weekday' => $day]))
                ->assertSessionHasErrors('schedule_weekday');
        }
        $this->post('/backup-policies', $this->payload(['schedule_type' => 'manual', 'schedule_time' => null, 'schedule_weekday' => null]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('backup_policies', ['schedule_type' => 'manual', 'schedule_time' => null]);
    }

    public function test_invalid_retention_and_missing_retention_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        foreach ([
            ['retention_days' => 0, 'retention_count' => null],
            ['retention_days' => -1, 'retention_count' => null],
            ['retention_days' => null, 'retention_count' => 0],
            ['retention_days' => null, 'retention_count' => null],
        ] as $retention) {
            $this->post('/backup-policies', $this->payload($retention))->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('backup_policies', 0);
    }

    public function test_method_change_rejects_existing_incompatible_credentials(): void
    {
        $this->actingAs(User::factory()->create());
        $policy = $this->policy();
        $device = $this->device();
        $policy->deviceBackupPolicies()->create($this->attach($policy, $device, $this->credential($device)));

        $this->put("/backup-policies/{$policy->id}", $this->payload(['method' => 'ftp_push', 'schedule_type' => 'manual']))
            ->assertSessionHasErrors('method');
        $this->assertSame('ssh_pull', $policy->fresh()->method);
    }
}
