<?php

namespace Tests\Feature;

use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\FtpAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\DeviceModelCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_model_suggestions_cover_every_vendor_and_filterable_mikrotik_family(): void
    {
        $catalog = app(DeviceModelCatalog::class)->forForm();
        $this->assertSame(Device::VENDORS, array_keys($catalog));
        foreach ($catalog as $kinds) {
            $this->assertNotEmpty($kinds);
        }
        $this->assertContains('TH1040', $catalog['A10 Networks']['firewall']['legacy']);
        $this->assertContains('TH1040', $catalog['A10 Networks']['router']['legacy']);
        $this->assertContains('TH4440', $catalog['A10 Networks']['firewall']['legacy']);
        $this->assertContains('TH14045', $catalog['A10 Networks']['router']['legacy']);
        $this->assertContains('FD1801S-C1', $catalog['C-DATA']['olt']['current']);
        $this->assertContains('FDC600Y', $catalog['C-DATA']['olt']['current']);
        $this->assertContains('CCR1036-8G-2S+', $catalog['MikroTik']['router']['legacy']);
        $this->assertContains('CCR1036-12G-4S', $catalog['MikroTik']['firewall']['legacy']);
        $this->assertContains('RB750Gr3 (hEX)', $catalog['MikroTik']['router']['current']);
        $this->assertContains('RB3011UiAS-RM', $catalog['MikroTik']['router']['legacy']);
        $this->assertContains('RB4011iGS+RM', $catalog['MikroTik']['router']['current']);
        $this->assertContains('L009UiGS-RM', $catalog['MikroTik']['router']['current']);
        $this->assertContains('CCR1072-1G-8S+', $catalog['MikroTik']['router']['legacy']);
        $this->assertContains('RB450Gx4', $catalog['MikroTik']['router']['current']);
        $this->assertContains('RB450', $catalog['MikroTik']['router']['legacy']);
        $this->assertContains('RB450G', $catalog['MikroTik']['firewall']['legacy']);
        $this->assertContains('CRS326-24G-2S+RM', $catalog['MikroTik']['switch']['current']);
        $this->assertContains('CRS304-4XG-IN', $catalog['MikroTik']['switch']['current']);
        $this->assertContains('CRS318-16P-2S+OUT', $catalog['MikroTik']['switch']['current']);
        $this->assertContains('CRS354-48P-4S+2Q+RM', $catalog['MikroTik']['switch']['current']);
        $this->assertNotContains('CCR1036-8G-2S+', $catalog['MikroTik']['switch']['legacy']);
        $this->assertNotContains('RB450G', $catalog['MikroTik']['switch']['current']);
        $this->assertContains('ASR1001-X', $catalog['Cisco']['router']['legacy']);
        $this->assertContains('ASR1009-X', $catalog['Cisco']['router']['legacy']);
        $this->assertContains('ASR 9903', $catalog['Cisco']['router']['current']);
        $this->assertNotContains('ASR 9903', $catalog['Cisco']['switch']['current']);
        $this->assertContains('SG-6000-E1600', $catalog['Hillstone']['firewall']['legacy']);
        $this->assertEmpty($catalog['Hillstone']['firewall']['current']);
        $this->assertContains('MA5800-X17', $catalog['Huawei']['olt']['current']);
        $this->assertContains('MA5680T', $catalog['Huawei']['olt']['legacy']);
        $this->assertContains('MA5608T', $catalog['Huawei']['olt']['legacy']);
        $this->assertNotContains('S5732-H24S6Q', $catalog['Huawei']['olt']['current']);
        $this->assertContains('NE8000 M4', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE8000 M14', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE8000 F1A', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE8000 X16', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE8000E F1A', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE8000E F2C', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE8000E X16', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE40E-X8A', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE40E-M2K-B', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE40E-F1A-14H24Q', $catalog['Huawei']['router']['current']);
        $this->assertContains('NE20E-S2E', $catalog['Huawei']['router']['legacy']);
        $this->assertContains('NE20E-S16A', $catalog['Huawei']['router']['legacy']);
        $this->assertNotContains('NE20E-S2E', $catalog['Huawei']['switch']['current']);
        $this->assertContains('S6720-30C-EI-24S-AC', $catalog['Huawei']['switch']['current']);
        $this->assertContains('S6730-H24X6C', $catalog['Huawei']['switch']['current']);
        $this->assertContains('S5732-H48S6Q', $catalog['Huawei']['switch']['current']);
        $this->assertContains('S5735-L24T4XE-A-V2', $catalog['Huawei']['switch']['current']);
        $this->assertContains('S6730-H28Y4C', $catalog['Huawei']['switch']['current']);
        $this->assertContains('CE6820H-48S6CQ', $catalog['Huawei']['switch']['current']);
        $this->assertContains('AN6000-17', $catalog['FiberHome']['olt']['current']);
        $this->assertContains('AN5000', $catalog['FiberHome']['olt']['legacy']);
        $this->assertContains('AN5516-04', $catalog['FiberHome']['olt']['legacy']);
        $this->assertContains('AN5516-06B', $catalog['FiberHome']['olt']['legacy']);
        $this->assertContains('V1600G1', $catalog['VSOL']['olt']['legacy']);
        $this->assertContains('V1600D4-L', $catalog['VSOL']['olt']['legacy']);
        $this->assertContains('V1600D8', $catalog['VSOL']['olt']['current']);
        $this->assertContains('V1600XG02', $catalog['VSOL']['olt']['current']);
        $this->assertContains('V1600G1WEO-B', $catalog['VSOL']['olt']['current']);
        $this->assertContains('V3600G1-C', $catalog['VSOL']['olt']['current']);
        $this->assertContains('V5600X7', $catalog['VSOL']['olt']['current']);
        $this->assertContains('V3600D8', $catalog['VSOL']['olt']['legacy']);
        $this->assertSame(['ZXA10 C600', 'ZXA10 C610', 'ZXA10 C650'], $catalog['ZTE']['olt']['current']);
        $this->assertSame(['ZXA10 C300', 'ZXA10 C320', 'ZXA10 C350'], $catalog['ZTE']['olt']['legacy']);
        $this->assertContains('ZXR10 5960-32DL', $catalog['ZTE']['switch']['legacy']);
        $this->assertNotContains('ZXR10 5960-32DL', $catalog['ZTE']['olt']['legacy']);
        $this->assertContains('DM4610 4GPON', $catalog['Datacom']['olt']['current']);
        $this->assertContains('DM4616 4XGSPON', $catalog['Datacom']['olt']['current']);
        $this->assertContains('DM4350', $catalog['Datacom']['switch']['current']);
        $this->assertContains('DM2104G2-EDD', $catalog['Datacom']['switch']['legacy']);
        $this->assertContains('DM3000', $catalog['Datacom']['switch']['legacy']);
        $this->assertNotContains('DM4350', $catalog['Datacom']['olt']['current']);
        $this->assertSame(['router'], array_keys($catalog['Juniper']));
        $this->assertContains('MX80', $catalog['Juniper']['router']['legacy']);
        $this->assertContains('MX104', $catalog['Juniper']['router']['legacy']);
        $this->assertContains('MX301', $catalog['Juniper']['router']['current']);
        $this->assertContains('MX2020', $catalog['Juniper']['router']['current']);
        $this->assertContains('OLT 50048', $catalog['Parks']['olt']['current']);
        $this->assertArrayNotHasKey('switch', $catalog['Hillstone']);
    }

    public function test_model_form_keeps_manual_entry_and_suggests_models_already_registered(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        Device::create(['site_id' => $site->id, 'name' => 'MK-EXEMPLO',
            'management_ip' => '192.0.2.10', 'vendor' => 'MikroTik', 'platform' => 'network',
            'device_kind' => 'router', 'model' => 'CCR1036-CUSTOM', 'is_active' => true]);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('devices.create'))->assertOk()
            ->assertSee('device-model-catalog-data')->assertSee('CCR1036-CUSTOM')
            ->assertSee('name="model"', false)->assertSee('device-model-options');
    }

    public function test_juniper_model_suggestions_remain_router_only_with_existing_switch(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        Device::create(['site_id' => $site->id, 'name' => 'JUNIPER-SWITCH',
            'management_ip' => '192.0.2.20', 'vendor' => 'Juniper', 'platform' => 'network',
            'device_kind' => 'switch', 'model' => 'EX4300-32F', 'is_active' => true]);
        Device::create(['site_id' => $site->id, 'name' => 'JUNIPER-ROUTER',
            'management_ip' => '192.0.2.21', 'vendor' => 'Juniper', 'platform' => 'network',
            'device_kind' => 'router', 'model' => 'MX-CUSTOM', 'is_active' => true]);

        $catalog = app(DeviceModelCatalog::class)->forForm();

        $this->assertSame(['router'], array_keys($catalog['Juniper']));
        $this->assertContains('MX-CUSTOM', $catalog['Juniper']['router']['known']);
    }

    public function test_cisco_router_form_data_excludes_catalyst_switches(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->get(route('devices.create'))->assertOk();
        $this->assertSame(1, preg_match('/<script id="device-model-catalog-data" type="application\/json">(.*?)<\/script>/s', $response->getContent(), $matches));
        $catalog = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);

        $this->assertContains('ASR1001-X', $catalog['Cisco']['router']['legacy']);
        $this->assertNotContains('C9300', $catalog['Cisco']['router']['legacy']);
        $this->assertContains('C9300', $catalog['Cisco']['switch']['current']);
        $this->assertContains('Nexus 3064PQ', $catalog['Cisco']['switch']['legacy']);
        $this->assertNotContains('Nexus 3064PQ', $catalog['Cisco']['router']['legacy']);
    }

    public function test_admin_can_purge_device_without_ftp_and_preserve_other_device_and_shared_policy(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $old = Device::create(['site_id' => $site->id, 'name' => 'MK-CGNAT',
            'management_ip' => '192.0.2.10', 'vendor' => 'MikroTik', 'platform' => 'network', 'is_active' => true]);
        $replacement = Device::create(['site_id' => $site->id, 'name' => 'A10-CGNAT',
            'management_ip' => '192.0.2.11', 'vendor' => 'A10 Networks', 'platform' => 'network', 'is_active' => true]);
        $policy = BackupPolicy::create(['name' => 'Compartilhada', 'method' => 'ssh_pull',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        DeviceBackupPolicy::create(['device_id' => $old->id, 'backup_policy_id' => $policy->id, 'is_active' => true]);
        DB::table('audit_events')->insert(['action' => 'device.backup_method.corrected', 'resource_type' => 'device',
            'resource_id' => (string) $old->id, 'result' => 'success', 'metadata' => '{}', 'created_at' => now()]);
        DB::table('audit_events')->insert(['action' => 'report.exported', 'resource_type' => 'report',
            'resource_id' => 'inventory', 'result' => 'success', 'metadata' => json_encode(['device_id' => $old->id]), 'created_at' => now()]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get(route('devices.purge.preview', $old))->assertOk()->assertSee('EXCLUIR EQUIPAMENTO MK-CGNAT');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55'])
            ->post(route('devices.purge', $old), ['confirmation' => 'EXCLUIR EQUIPAMENTO MK-CGNAT'])
            ->assertRedirect(route('devices.index'));

        $this->assertDatabaseMissing('devices', ['id' => $old->id]);
        $this->assertDatabaseHas('devices', ['id' => $replacement->id]);
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id]);
        $this->assertDatabaseMissing('audit_events', ['action' => 'device.backup_method.corrected', 'resource_id' => (string) $old->id]);
        $this->assertDatabaseMissing('audit_events', ['resource_type' => 'report', 'resource_id' => 'inventory']);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'device.purged', 'resource_type' => 'device', 'resource_id' => (string) $old->id,
            'resource_label' => 'MK-CGNAT', 'actor_user_id' => $admin->id, 'ip_address' => '192.0.2.55',
        ]);
        $this->get(route('audit.index'))->assertOk()->assertSeeText('MK-CGNAT');
    }

    public function test_purge_rejects_device_with_backup_still_running(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'MK-CGNAT',
            'management_ip' => '192.0.2.10', 'vendor' => 'MikroTik', 'platform' => 'network', 'is_active' => true]);
        $policy = BackupPolicy::create(['name' => 'Teste', 'method' => 'ssh_pull',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        $association = DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $policy->id, 'is_active' => true]);
        BackupExecution::create(['device_backup_policy_id' => $association->id, 'backup_policy_id' => $policy->id,
            'device_id' => $device->id, 'origin' => 'manual', 'status' => 'running']);
        $this->actingAs(User::factory()->admin()->create());

        $this->from(route('devices.purge.preview', $device))
            ->post(route('devices.purge', $device), ['confirmation' => 'EXCLUIR EQUIPAMENTO MK-CGNAT'])
            ->assertRedirect(route('devices.purge.preview', $device))->assertSessionHasErrors('confirmation');
        $this->assertDatabaseHas('devices', ['id' => $device->id, 'is_active' => true]);
        $this->assertDatabaseMissing('device_purge_requests', ['device_id' => $device->id]);
    }

    public function test_guest_cannot_access_devices(): void
    {
        $this->get('/devices')
            ->assertRedirect('/login');
    }

    public function test_authenticated_user_can_view_devices(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/devices')
            ->assertOk()
            ->assertSee('Equipamentos');
    }

    public function test_device_list_shows_current_policy_names_without_method_labels(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'MK-BORDA-01',
            'management_ip' => '192.0.2.10', 'vendor' => 'MikroTik', 'platform' => 'network', 'is_active' => true]);
        foreach ([['MikroTik SSH', 'ssh_pull'], ['MikroTik FTP', 'ftp_push']] as [$name, $method]) {
            $policy = BackupPolicy::create(['name' => $name, 'method' => $method,
                'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
            DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $policy->id,
                'is_active' => true]);
        }
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $cell = '//tr[@data-list-row="devices-rows"]/td[@data-label="Políticas de backup"]';
        $this->assertSame('MikroTik FTP · MikroTik SSH', trim($html->evaluate('string('.$cell.'//span[contains(@class, "entity-cell__title")])')));
        $this->assertStringNotContainsString('Envio via FTP', $html->evaluate('string('.$cell.')'));
        $this->assertStringNotContainsString('Coleta via SSH', $html->evaluate('string('.$cell.')'));
    }

    public function test_mikrotik_without_ftp_account_shows_policy_prerequisite_and_prefilled_account_link(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'MK-POP-VARAN',
            'management_ip' => '192.0.2.20', 'vendor' => 'MikroTik', 'platform' => 'network', 'is_active' => true]);
        BackupPolicy::create(['name' => 'MikroTik FTP', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $dialog = '//dialog[@id="device-policy-'.$device->id.'"]';
        $this->assertSame('MikroTik FTP', trim($html->evaluate('string('.$dialog.'//section[@aria-label="Preparar MikroTik FTP"]/h3)')));
        $this->assertSame(route('ftp.index', ['create' => 1, 'device_id' => $device->id]),
            $html->evaluate('string('.$dialog.'//a[normalize-space()="Criar conta FTP"]/@href)'));

        $ftp = $this->html($this->get(route('ftp.index', ['create' => 1, 'device_id' => $device->id]))->assertOk()->getContent());
        $this->assertSame((string) $device->id, $ftp->evaluate('string(//select[@id="device_id"]/option[@selected]/@value)'));
    }

    public function test_huawei_router_policy_modal_links_to_prefilled_ftp_account_creation(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'BGP-NE8000-M8',
            'management_ip' => '192.0.2.21', 'vendor' => 'Huawei', 'platform' => 'network',
            'device_kind' => 'router', 'device_function' => 'BGP', 'model' => 'NE8000 M8', 'is_active' => true]);
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $dialog = '//dialog[@id="device-policy-'.$device->id.'"]';
        $this->assertSame('Huawei FTP', trim($html->evaluate('string('.$dialog.'//section[@aria-label="Preparar Huawei FTP"]/h3)')));
        $this->assertSame(route('ftp.index', ['create' => 1, 'device_id' => $device->id]),
            $html->evaluate('string('.$dialog.'//a[normalize-space()="Criar conta FTP"]/@href)'));

        $ftp = $this->html($this->get(route('ftp.index', ['create' => 1, 'device_id' => $device->id]))->assertOk()->getContent());
        $this->assertSame((string) $device->id, $ftp->evaluate('string(//select[@id="device_id"]/option[@selected]/@value)'));
    }

    public function test_zte_olt_shows_ftp_account_step_before_policy_association(): void
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'OLT-LIBANESA',
            'management_ip' => '192.0.2.30', 'vendor' => 'ZTE', 'platform' => 'olt', 'is_active' => true]);
        $policy = BackupPolicy::create(['name' => 'FTP OLT cliente', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        $this->actingAs(User::factory()->admin()->create());

        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $dialog = '//dialog[@id="device-policy-'.$device->id.'"]';
        $this->assertSame('ZTE FTP', trim($html->evaluate('string('.$dialog.'//section[@aria-label="Preparar ZTE FTP"]/h3)')));
        $this->assertSame(route('ftp.index', ['create' => 1, 'device_id' => $device->id]),
            $html->evaluate('string('.$dialog.'//a[normalize-space()="Criar conta FTP"]/@href)'));

        $account = new FtpAccount(['device_id' => $device->id, 'account_uuid' => (string) Str::uuid(),
            'home_layout' => 'account', 'purpose' => 'backup', 'username' => 'zteexample', 'is_active' => true]);
        $account->secret = 'SyntheticPassword123!';
        $account->provisioned_at = now();
        $account->save();

        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $this->assertSame((string) $policy->id,
            $html->evaluate('string('.$dialog.'//select[@name="backup_policy_id"]/option[contains(text(), "FTP OLT cliente")]/@value)'));
    }

    public function test_authenticated_user_can_create_device(): void
    {
        $user = User::factory()->create();

        $site = Site::create([
            'name' => 'POP Principal',
            'code' => 'POP-01',
            'is_active' => true,
        ]);

        $response = $this
            ->actingAs($user)
            ->post('/devices', [
                'site_id' => $site->id,
                'name' => 'CCR Borda',
                'hostname' => 'mk-borda-01',
                'management_ip' => '192.0.2.10',
                'vendor' => 'MikroTik',
                'model' => 'CCR2004',
                'os_version' => 'RouterOS 7',
                'notes' => 'Equipamento de teste',
                'is_active' => '1',
            ]);

        $response->assertRedirect(route('devices.index'));

        $this->assertDatabaseHas('devices', [
            'site_id' => $site->id,
            'name' => 'CCR Borda',
            'management_ip' => '192.0.2.10',
            'vendor' => 'MikroTik',
            'is_active' => true,
        ]);
    }

    public function test_management_ip_must_be_unique(): void
    {
        $user = User::factory()->create();

        $site = Site::create([
            'name' => 'POP Principal',
            'is_active' => true,
        ]);

        Device::create([
            'site_id' => $site->id,
            'name' => 'Device 1',
            'management_ip' => '192.0.2.10',
            'vendor' => 'MikroTik',
            'is_active' => true,
        ]);

        $response = $this
            ->actingAs($user)
            ->from('/devices/create')
            ->post('/devices', [
                'site_id' => $site->id,
                'name' => 'Device 2',
                'management_ip' => '192.0.2.10',
                'vendor' => 'Huawei',
                'is_active' => '1',
            ]);

        $response
            ->assertRedirect('/devices/create')
            ->assertSessionHasErrors('management_ip');
    }

    public function test_device_name_must_be_unique_even_with_different_ip_or_letter_case(): void
    {
        $site = Site::create(['name' => 'POP Principal', 'is_active' => true]);
        Device::create(['site_id' => $site->id, 'name' => 'OLT-VARAN', 'management_ip' => '192.0.2.10',
            'vendor' => 'ZTE', 'platform' => 'olt', 'is_active' => true]);
        $this->actingAs(User::factory()->create())
            ->from(route('devices.index'))
            ->post(route('devices.store'), ['site_id' => $site->id, 'name' => '  olt-varan  ',
                'management_ip' => '192.0.2.11', 'vendor' => 'ZTE', 'device_kind' => 'olt', 'is_active' => '1'])
            ->assertRedirect(route('devices.index'))
            ->assertSessionHasErrors(['name' => 'Já existe um equipamento com este nome.']);
        $this->assertDatabaseCount('devices', 1);
    }

    public function test_device_edit_cannot_use_another_name_and_can_keep_its_own(): void
    {
        $site = Site::create(['name' => 'POP Principal', 'is_active' => true]);
        Device::create(['site_id' => $site->id, 'name' => 'OLT-VARAN', 'management_ip' => '192.0.2.10',
            'vendor' => 'ZTE', 'platform' => 'olt', 'is_active' => true]);
        $other = Device::create(['site_id' => $site->id, 'name' => 'OLT-LIBANESA', 'management_ip' => '192.0.2.11',
            'vendor' => 'ZTE', 'platform' => 'olt', 'is_active' => true]);
        $this->actingAs(User::factory()->create())
            ->from(route('devices.edit', $other))
            ->put(route('devices.update', $other), ['site_id' => $site->id, 'name' => 'olt-varan',
                'management_ip' => '192.0.2.11', 'vendor' => 'ZTE', 'device_kind' => 'olt', 'is_active' => '1'])
            ->assertRedirect(route('devices.edit', $other))
            ->assertSessionHasErrors('name');
        $this->assertSame('OLT-LIBANESA', $other->fresh()->name);

        $this->put(route('devices.update', $other), ['site_id' => $site->id, 'name' => 'OLT-LIBANESA',
            'management_ip' => '192.0.2.11', 'vendor' => 'ZTE', 'device_kind' => 'olt', 'is_active' => '1'])
            ->assertRedirect(route('devices.index'));
    }

    public function test_device_requires_valid_ip(): void
    {
        $user = User::factory()->create();

        $site = Site::create([
            'name' => 'POP Principal',
            'is_active' => true,
        ]);

        $response = $this
            ->actingAs($user)
            ->from('/devices/create')
            ->post('/devices', [
                'site_id' => $site->id,
                'name' => 'Device inválido',
                'management_ip' => '999.999.999.999',
                'vendor' => 'Generic',
                'is_active' => '1',
            ]);

        $response
            ->assertRedirect('/devices/create')
            ->assertSessionHasErrors('management_ip');
    }

    public function test_authenticated_user_can_update_device(): void
    {
        $user = User::factory()->create();

        $site = Site::create([
            'name' => 'POP Principal',
            'is_active' => true,
        ]);

        $device = Device::create([
            'site_id' => $site->id,
            'name' => 'Device Antigo',
            'management_ip' => '192.0.2.10',
            'vendor' => 'MikroTik',
            'is_active' => true,
        ]);

        $this
            ->actingAs($user)
            ->put("/devices/{$device->id}", [
                'site_id' => $site->id,
                'name' => 'Device Atualizado',
                'management_ip' => '192.0.2.11',
                'vendor' => 'Huawei',
                'model' => 'NE40',
                'is_active' => '0',
            ])
            ->assertRedirect(route('devices.index'));

        $this->assertDatabaseHas('devices', [
            'id' => $device->id,
            'name' => 'Device Atualizado',
            'management_ip' => '192.0.2.11',
            'vendor' => 'Huawei',
            'is_active' => false,
        ]);
    }

    public function test_authenticated_user_can_delete_device(): void
    {
        // Destroy is admin-only (devices.delete) since ADMIN-3.
        $user = User::factory()->admin()->create();

        $site = Site::create([
            'name' => 'POP Principal',
            'is_active' => true,
        ]);

        $device = Device::create([
            'site_id' => $site->id,
            'name' => 'Device Temporário',
            'management_ip' => '192.0.2.20',
            'vendor' => 'Generic',
            'is_active' => true,
        ]);

        $this
            ->actingAs($user)
            ->delete("/devices/{$device->id}")
            ->assertRedirect(route('devices.index'));

        $this->assertDatabaseMissing('devices', [
            'id' => $device->id,
        ]);
    }

    public function test_ip_change_discards_observation_and_empty_trust_is_rejected(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'MK', 'management_ip' => '192.0.2.10',
            'vendor' => 'MikroTik', 'is_active' => true]);
        $device->ssh_observed_algorithm = 'ssh-rsa';
        $device->ssh_observed_fingerprint = 'SHA256:'.str_repeat('A', 43);
        $device->ssh_observed_at = now();
        $device->save();
        $this->actingAs(User::factory()->create())->put(route('devices.update', $device), [
            'site_id' => $site->id, 'name' => 'MK', 'management_ip' => '192.0.2.11',
            'vendor' => 'MikroTik', 'is_active' => '1',
        ])->assertRedirect(route('devices.index'));
        $this->assertNull($device->fresh()->ssh_observed_fingerprint);
        $this->post(route('devices.ssh-host-key.trust', $device), ['ssh_host_key_fingerprint' => 'SHA256:'.str_repeat('B', 43)])
            ->assertSessionHasErrors('ssh_host_key');
        $this->assertNull($device->fresh()->ssh_host_key_fingerprint);
    }

    private function html(string $content): \DOMXPath
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$content, LIBXML_NONET);

        return new \DOMXPath($document);
    }

    public function test_vendor_select_includes_supported_catalog_and_keeps_model_and_type_fields(): void
    {
        $this->actingAs(User::factory()->operator()->create());
        $expected = ['A10 Networks', 'C-DATA', 'Cisco', 'Datacom', 'FiberHome', 'Hillstone', 'Huawei', 'Intelbras',
            'Juniper', 'MikroTik', 'Parks', 'VSOL', 'ZTE'];
        foreach (['devices.create', 'devices.index'] as $route) {
            $html = $this->html($this->get(route($route))->assertOk()->getContent());
            $options = $html->query('//select[@name="vendor"][@required]/option');
            $values = [];
            foreach ($options as $option) {
                $values[] = $option->getAttribute('value');
            }
            $this->assertSame(['', ...$expected, '__other__'], $values);
            $this->assertSame(0, $html->query('//input[@name="vendor"]')->length);
            $this->assertSame(1, $html->query('//input[@name="model"][@type="text"]')->length);
            $this->assertSame('Digite o modelo', $html->evaluate('string(//input[@name="model"]/@placeholder)'));
            $this->assertSame('24', $html->evaluate('string(//input[@name="expected_ftp_interval_hours"]/@value)'));
            $this->assertSame(5, $html->query('//select[@name="device_kind"]/option')->length);
            $this->assertSame('Firewall', $html->evaluate('string(//select[@name="device_kind"]/option[@value="firewall"])'));
            $this->assertSame(1, $html->query('//input[@name="device_function"][@type="text"][not(@list)]')->length);
        }
    }

    public function test_creation_normalizes_catalog_vendors_and_accepts_other_manufacturers(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $this->actingAs(User::factory()->operator()->create());
        $data = ['site_id' => $site->id, 'name' => 'Router', 'management_ip' => '192.0.2.10',
            'model' => 'Modelo livre sem catálogo', 'is_active' => 1];
        $cases = array_merge(Device::VENDORS, ['HUAWEI', 'huawei', 'Mikrotik', 'mikrotik', ' MiKroTik ', ' a10 networks ', 'HILLSTONE']);
        foreach ($cases as $index => $vendor) {
            $ip = '192.0.2.'.(10 + $index);
            $interface = Device::normalizeVendor($vendor) === 'A10 Networks' ? 'management' : null;
            $this->post(route('devices.store'), array_replace($data, ['name' => 'Router '.$index,
                'vendor' => $vendor, 'management_ip' => $ip,
                'a10_transfer_interface' => $interface]))
                ->assertRedirect(route('devices.index'))->assertSessionHasNoErrors();
            $this->assertDatabaseHas('devices', ['management_ip' => $ip, 'vendor' => Device::normalizeVendor($vendor),
                'model' => $data['model'], 'a10_transfer_interface' => $interface]);
        }
        $this->post(route('devices.store'), array_replace($data, ['vendor' => '__other__',
            'vendor_other' => 'Ubiquiti', 'management_ip' => '192.0.2.100']))
            ->assertRedirect(route('devices.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('devices', ['management_ip' => '192.0.2.100', 'vendor' => 'Ubiquiti']);
        foreach (['', ['Huawei'], "Invalid\nVendor"] as $vendor) {
            $this->post(route('devices.store'), array_replace($data, ['vendor' => $vendor, 'management_ip' => '192.0.2.100']))
                ->assertSessionHasErrors('vendor');
        }
        $this->post(route('devices.store'), array_replace($data, ['vendor' => '__other__',
            'vendor_other' => '', 'management_ip' => '192.0.2.101']))->assertSessionHasErrors('vendor');
    }

    public function test_a10_requires_an_explicit_transfer_interface(): void
    {
        $site = Site::create(['name' => 'POP A10', 'is_active' => true]);
        $this->actingAs(User::factory()->operator()->create());
        $payload = ['site_id' => $site->id, 'name' => 'CGNAT A10', 'management_ip' => '192.0.2.20',
            'vendor' => 'A10 Networks', 'device_kind' => 'router', 'is_active' => 1];
        $this->post(route('devices.store'), $payload)->assertSessionHasErrors('a10_transfer_interface');
        $this->post(route('devices.store'), $payload + ['a10_transfer_interface' => 'management'])
            ->assertRedirect(route('devices.index'));
        $this->assertDatabaseHas('devices', ['name' => 'CGNAT A10', 'a10_transfer_interface' => 'management']);
        $this->get(route('devices.edit', Device::firstOrFail()))->assertOk()
            ->assertSee('Saída do backup A10')
            ->assertSee('value="management" selected', false);
    }

    public function test_known_legacy_vendor_is_selected_and_normalized_only_when_saved(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $this->actingAs(User::factory()->operator()->create());
        $device = Device::create(['site_id' => $site->id, 'name' => 'Router', 'management_ip' => '192.0.2.10',
            'vendor' => ' hUaWeI ', 'platform' => 'olt', 'is_active' => true]);
        $html = $this->html($this->get(route('devices.edit', $device))->assertOk()->getContent());
        $this->assertSame('Huawei', $html->evaluate('string(//select[@name="vendor"]/option[@selected]/@value)'));
        $this->assertSame(count(Device::VENDORS) + 2, $html->query('//select[@name="vendor"]/option')->length);
        $this->assertSame(' hUaWeI ', $device->fresh()->vendor);
        $this->put(route('devices.update', $device), ['site_id' => $site->id, 'name' => 'Router atualizado',
            'management_ip' => $device->management_ip, 'vendor' => 'HUAWEI', 'platform' => 'olt', 'is_active' => 1])
            ->assertRedirect(route('devices.index'))->assertSessionHasNoErrors();
        $this->assertSame('Huawei', $device->fresh()->vendor);
        $this->assertSame('olt', $device->fresh()->platform);
    }

    public function test_unknown_vendor_can_be_kept_replaced_and_used_for_creation(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $this->actingAs(User::factory()->operator()->create());
        $device = Device::create(['site_id' => $site->id, 'name' => 'Legacy', 'management_ip' => '192.0.2.10',
            'vendor' => 'Acme Legacy', 'is_active' => true]);
        $data = ['site_id' => $site->id, 'name' => 'Legacy atualizado', 'management_ip' => $device->management_ip,
            'vendor' => 'Acme Legacy', 'model' => 'Modelo legado', 'is_active' => 1];
        $html = $this->html($this->get(route('devices.edit', $device))->assertOk()->getContent());
        $this->assertSame('Acme Legacy', $html->evaluate('string(//select[@name="vendor"]/option[@selected]/@value)'));
        $this->assertSame('Acme Legacy', $html->evaluate('string(//select[@name="vendor"]/option[@selected])'));
        $this->put(route('devices.update', $device), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Acme Legacy', $device->fresh()->vendor);
        $this->assertSame('Modelo legado', $device->fresh()->model);
        $this->put(route('devices.update', $device), array_replace($data, ['vendor' => 'Outra marca']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Outra marca', $device->fresh()->vendor);
        $this->post(route('devices.store'), array_replace($data, ['name' => 'Legacy 2', 'management_ip' => '192.0.2.11']))->assertRedirect()->assertSessionHasNoErrors();

        $this->from(route('devices.edit', $device))->put(route('devices.update', $device), array_replace($data, ['name' => '']))
            ->assertRedirect(route('devices.edit', $device))->assertSessionHasErrors('name');
        $retry = $this->html($this->get(route('devices.edit', $device))->assertOk()->getContent());
        $this->assertSame('Acme Legacy', $retry->evaluate('string(//select[@name="vendor"]/option[@selected]/@value)'));

        $this->put(route('devices.update', $device), array_replace($data, ['vendor' => ' mikrotik ']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('MikroTik', $device->fresh()->vendor);
        $this->put(route('devices.update', $device), $data)->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_vendor_listing_and_search_preserve_existing_records_without_leaking_legacy_options(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $vendors = ['HUAWEI', 'huawei', 'Mikrotik', 'MikroTik', 'Acme Legacy'];
        foreach ($vendors as $index => $vendor) {
            Device::create(['site_id' => $site->id, 'name' => 'Router '.$index,
                'management_ip' => '192.0.2.'.(10 + $index), 'vendor' => $vendor, 'is_active' => true]);
        }
        $this->actingAs(User::factory()->operator()->create());
        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        foreach ($vendors as $index => $vendor) {
            $row = '//tr[@data-list-row="devices-rows"][contains(@data-search, "router '.$index.' ")]';
            $this->assertSame(Device::normalizeVendor($vendor), $html->evaluate('string('.$row.'/td[@data-label="Fabricante / Modelo"]//span[@class="entity-cell__title"])'));
            $this->assertStringContainsString(mb_strtolower($vendor), $html->evaluate('string('.$row.'/@data-search)'));
            $this->assertSame($vendor, Device::where('name', 'Router '.$index)->value('vendor'));
        }
        $this->assertSame(0, $html->query('//dialog//select[@name="vendor"]/option[@value="Acme Legacy"]')->length);
    }

    public function test_create_modal_does_not_inherit_the_last_listed_device(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        Device::create(['site_id' => $site->id, 'name' => 'Existing router', 'hostname' => 'existing-host',
            'management_ip' => '192.0.2.10', 'vendor' => 'MikroTik', 'is_active' => true]);
        $this->actingAs(User::factory()->operator()->create());
        $response = $this->get(route('devices.index'))->assertOk();
        $html = $this->html($response->getContent());
        $form = '//dialog[@id="device-create-dialog"]//form';
        $this->assertSame('POST', $html->evaluate('string('.$form.'/@method)'));
        $this->assertSame(route('devices.store'), $html->evaluate('string('.$form.'/@action)'));
        $this->assertSame(0, $html->query($form.'//input[@name="_method"]')->length);
        foreach (['name', 'management_ip'] as $field) {
            $this->assertSame('', $html->evaluate('string('.$form.'//input[@name="'.$field.'"]/@value)'));
        }
        $this->assertSame(1, $html->query($form.'//input[@name="name"][@required]')->length);
        $this->assertSame(0, $html->query($form.'//input[@name="hostname"]')->length);
        $this->assertSame('', $html->evaluate('string('.$form.'//select[@name="device_kind"]/option[@selected]/@value)'));
        $this->assertSame(1, $html->query($form.'//select[@name="device_kind"]/option[@selected]')->length);
        $this->assertSame('24', $html->evaluate('string('.$form.'//input[@name="expected_ftp_interval_hours"]/@value)'));
        $this->assertSame('Cadastrar equipamento', trim($html->evaluate('string('.$form.'//button[@type="submit"])')));
    }

    public function test_device_kind_and_function_are_saved_and_edit_uses_the_create_modal_layout(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $this->actingAs(User::factory()->operator()->create());
        $data = ['site_id' => $site->id, 'name' => 'NE8000 M8', 'management_ip' => '192.0.2.10',
            'vendor' => 'Huawei', 'model' => 'NE8000 M8', 'device_kind' => 'router',
            'device_function' => 'BGP', 'is_active' => 1];

        $this->post(route('devices.store'), $data)->assertRedirect(route('devices.index'))->assertSessionHasNoErrors();
        $device = Device::where('name', 'NE8000 M8')->firstOrFail();
        $this->assertSame('network', $device->platform);
        $this->assertSame('router', $device->device_kind);
        $this->assertSame('BGP', $device->device_function);

        $html = $this->html($this->get(route('devices.edit', $device))->assertOk()->getContent());
        $form = '//dialog[@id="device-edit-dialog"]//form';
        $this->assertSame(1, $html->query($form.'/div[contains(@class, "form-create-modal__body")]')->length);
        $this->assertSame('PUT', $html->evaluate('string('.$form.'//input[@name="_method"]/@value)'));
        $this->assertSame('router', $html->evaluate('string('.$form.'//select[@name="device_kind"]/option[@selected]/@value)'));
        $this->assertSame('BGP', $html->evaluate('string('.$form.'//input[@name="device_function"]/@value)'));
        $this->assertSame('', $html->evaluate('string('.$form.'//input[@name="expected_ftp_interval_hours"]/@value)'));
        $this->assertSame(0, $html->query($form.'//input[@name="hostname"]')->length);
        $this->assertSame(route('devices.index'), $html->evaluate('string('.$form.'//a[@data-close-device-edit][normalize-space()="Cancelar"]/@href)'));
        $this->assertSame(route('devices.index'), $html->evaluate('string(//dialog[@id="device-edit-dialog"]//a[@aria-label="Fechar"]/@href)'));
        $this->assertSame(0, $html->query($form.'//button[@data-show-device-settings]')->length);

        $this->put(route('devices.update', $device), array_replace($data, ['name' => 'NE8000 M4', 'device_function' => 'BNG']))
            ->assertRedirect(route('devices.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('devices', ['id' => $device->id, 'name' => 'NE8000 M4',
            'device_kind' => 'router', 'device_function' => 'BNG', 'platform' => 'network']);

        $this->post(route('devices.store'), array_replace($data, ['name' => 'NE8000 OLT', 'management_ip' => '192.0.2.11',
            'device_kind' => 'olt', 'device_function' => 'Acesso']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('devices', ['management_ip' => '192.0.2.11', 'device_kind' => 'olt',
            'device_function' => 'Acesso', 'platform' => 'olt']);
        $this->post(route('devices.store'), array_replace($data, ['name' => 'NE8000 Firewall', 'management_ip' => '192.0.2.13',
            'device_kind' => 'firewall', 'device_function' => 'Firewall']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('devices', ['management_ip' => '192.0.2.13', 'device_kind' => 'firewall',
            'platform' => 'network']);
        $this->post(route('devices.store'), array_replace($data, ['management_ip' => '192.0.2.12',
            'device_kind' => 'invalid']))->assertSessionHasErrors('device_kind');
    }

    public function test_equipment_actions_keep_only_compatible_ftp_in_a_small_modal(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $huawei = Device::create(['site_id' => $site->id, 'name' => 'Huawei Switch',
            'management_ip' => '192.0.2.20', 'vendor' => 'Huawei', 'platform' => 'network', 'is_active' => true]);
        $vsol = Device::create(['site_id' => $site->id, 'name' => 'VSOL V1600GT',
            'management_ip' => '192.0.2.21', 'vendor' => 'VSOL', 'model' => 'V1600GT', 'platform' => 'olt', 'is_active' => true]);
        $vsol->ssh_observed_algorithm = 'ssh-rsa';
        $vsol->ssh_observed_fingerprint = 'SHA256:'.str_repeat('A', 43);
        $vsol->save();
        $this->actingAs(User::factory()->operator()->create());

        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $this->assertSame(1, $html->query('//button[@data-open-device-access="'.$huawei->id.'"]')->length);
        $this->assertSame(1, $html->query('//dialog[@id="device-access-dialog-'.$huawei->id.'"][contains(@class, "form-create-modal")]')->length);
        $this->assertSame(1, $html->query('//dialog[@id="device-access-dialog-'.$huawei->id.'"]//div[contains(@class, "form-create-modal__body")]')->length);
        $this->assertSame(0, $html->query('//button[@data-open-device-access="'.$vsol->id.'"]')->length);
        $ftp = $this->html($this->get(route('devices.edit', [$huawei, 'olt_wizard' => 1]))->assertOk()->getContent());
        $this->assertSame(1, $ftp->query('//dialog[@id="olt-wizard"][contains(@class, "device-ftp-wizard")]')->length);
        $this->assertSame(1, $ftp->query('//dialog[@id="olt-wizard"]//button[@id="close-olt-wizard"][contains(@class, "modal__close")]')->length);
        $this->assertSame(route('devices.edit', [$huawei, 'olt_wizard' => 1]),
            $html->evaluate('string(//dialog[@id="device-access-dialog-'.$huawei->id.'"]//a[contains(., "Abrir assistente FTP")]/@href)'));
        $this->assertSame(0, $html->query('//dialog[@id="device-access-dialog-'.$vsol->id.'"]')->length);

        $account = new FtpAccount(['device_id' => $huawei->id, 'account_uuid' => (string) Str::uuid(),
            'home_layout' => 'account', 'purpose' => 'backup', 'username' => 'huawei-ftp', 'is_active' => true]);
        $account->secret = 'SyntheticPassword123!';
        $account->save();
        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $this->assertSame(0, $html->query('//button[@data-open-device-access="'.$huawei->id.'"]')->length);
        $this->assertSame(0, $html->query('//dialog[@id="device-access-dialog-'.$huawei->id.'"]')->length);

        $account->update(['is_active' => false]);
        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        $this->assertSame(0, $html->query('//button[@data-open-device-access="'.$huawei->id.'"]')->length);
    }

    public function test_optional_hostname_is_preserved_when_the_equipment_is_renamed(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $this->actingAs(User::factory()->operator()->create());
        $data = ['site_id' => $site->id, 'name' => 'Router A', 'hostname' => 'Router A',
            'management_ip' => '192.0.2.10', 'vendor' => 'MikroTik', 'is_active' => 1];
        $this->post(route('devices.store'), $data)->assertRedirect(route('devices.index'));
        $device = Device::firstOrFail();
        $this->assertSame('Router A', $device->hostname);
        $edit = $this->html($this->get(route('devices.edit', $device))->assertOk()->getContent());
        $this->assertSame(0, $edit->query('//input[@name="hostname"]')->length);

        $update = $data;
        unset($update['hostname']);
        $this->put(route('devices.update', $device), array_replace($update, ['name' => 'Router B']))->assertRedirect();
        $this->assertSame('Router A', $device->fresh()->hostname);
        $this->get(route('devices.index'))->assertOk()->assertSee('Router A · 192.0.2.10');

        $this->post(route('devices.store'), array_replace($data, ['name' => 'Router C', 'hostname' => '', 'management_ip' => '192.0.2.11']))->assertRedirect();
        $this->assertNull(Device::where('name', 'Router C')->firstOrFail()->hostname);
        $this->post(route('devices.store'), array_replace($data, ['name' => ' ', 'management_ip' => '192.0.2.12']))->assertSessionHasErrors('name');
    }

    public function test_legacy_devices_show_only_a_distinct_hostname_and_keep_search_metadata(): void
    {
        $site = Site::create(['name' => 'POP', 'is_active' => true]);
        $cases = [
            ['name' => 'Router A', 'hostname' => 'Router A', 'secondary' => '192.0.2.10'],
            ['name' => 'Router B', 'hostname' => '  router b  ', 'secondary' => '192.0.2.11'],
            ['name' => 'Router C', 'hostname' => null, 'secondary' => '192.0.2.12'],
            ['name' => 'Router D', 'hostname' => 'mk-d.example', 'secondary' => 'mk-d.example · 192.0.2.13'],
        ];
        foreach ($cases as $index => $case) {
            Device::create(['site_id' => $site->id, 'name' => $case['name'], 'hostname' => $case['hostname'],
                'management_ip' => '192.0.2.'.(10 + $index), 'vendor' => 'MikroTik', 'is_active' => true]);
        }
        $this->actingAs(User::factory()->viewer()->create());
        $html = $this->html($this->get(route('devices.index'))->assertOk()->getContent());
        foreach ($cases as $case) {
            $cell = '//tr[@data-list-row="devices-rows"]/td[@data-label="Equipamento"][.//span[@class="entity-cell__title" and text()="'.$case['name'].'"]]';
            $this->assertSame(1, $html->query($cell)->length);
            $this->assertSame($case['secondary'], trim($html->evaluate('string('.$cell.'//span[@class="entity-cell__meta tech-value"])')));
            $search = $html->evaluate('string('.$cell.'/../@data-search)');
            $this->assertStringContainsString(mb_strtolower($case['name']), $search);
            $this->assertStringContainsString(Device::where('name', $case['name'])->value('management_ip'), $search);
            if ($case['hostname']) {
                $this->assertStringContainsString(mb_strtolower(trim($case['hostname'])), $search);
            }
            $this->assertSame($case['hostname'], Device::where('name', $case['name'])->value('hostname'));
        }
        $this->assertSame('devices-rows', $html->evaluate('string(//input[@data-list-search]/@data-list-search)'));
    }
}
