<?php

namespace Tests\Feature;

use App\Models\BackupArtifact;
use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Credential;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\Site;
use App\Models\User;
use App\Services\ArtifactStorage;
use App\Services\ConfigurationVersions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfigurationVersionsTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/config-versions-'.bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        config()->set('backup.storage_root', $this->root);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
        parent::tearDown();
    }

    private function source(string $method = 'ftp_push'): DeviceBackupPolicy
    {
        $site = Site::create(['name' => 'TEST', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'ROUTER', 'management_ip' => '192.0.2.1', 'vendor' => 'Huawei', 'platform' => 'network', 'is_active' => true]);
        $policy = BackupPolicy::create(['name' => 'Backup de configuração', 'method' => $method, 'artifact_mode' => 'config', 'schedule_type' => 'manual', 'retention_days' => 30, 'is_active' => true]);
        $credential = new Credential(['device_id' => $device->id, 'name' => 'SSH', 'type' => 'ssh', 'username' => 'backup', 'is_active' => true]);
        $credential->secret = 'test-secret';
        $credential->save();

        return DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $policy->id, 'credential_id' => $credential->id, 'is_active' => true]);
    }

    private function artifact(DeviceBackupPolicy $source, string $at, string $text): BackupArtifact
    {
        $job = BackupExecution::create(['device_backup_policy_id' => $source->id, 'backup_policy_id' => $source->backup_policy_id,
            'device_id' => $source->device_id, 'credential_id' => $source->credential_id,
            'origin' => $source->backupPolicy->method === 'ftp_push' ? 'ftp_received' : 'manual',
            'status' => 'succeeded', 'attempt' => 1]);
        $time = CarbonImmutable::parse($at, 'UTC');
        $relative = 'Backup Manager/TEST/ROUTER/02-10-2026/ROUTER_'.$time->format('YmdHis').'-exec-'.$job->id.'.cfg';
        $path = $this->root.'/'.$relative;
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $text);
        $artifact = BackupArtifact::create(['backup_execution_id' => $job->id, 'device_id' => $job->device_id,
            'backup_policy_id' => $job->backup_policy_id, 'type' => 'config', 'storage' => 'local',
            'relative_path' => $relative, 'original_filename' => basename($relative), 'size_bytes' => strlen($text),
            'sha256' => hash('sha256', $text), 'validated_at' => $time]);
        $artifact->created_at = $time;
        $artifact->save();

        return $artifact->fresh();
    }

    public function test_each_ftp_backup_is_listed_and_can_be_compared_even_within_one_hour(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $source = $this->source();
        $first = $this->artifact($source, '2026-10-02 10:00:00', "interface A\n ip address 192.0.2.1\n");
        $second = $this->artifact($source, '2026-10-02 10:40:00', "interface A\n ip address 192.0.2.2\n");
        $third = $this->artifact($source, '2026-10-02 12:00:00', "interface A\n ip address 192.0.2.3\n");

        $versions = app(ConfigurationVersions::class)->forArtifact($third);
        $this->assertCount(3, $versions);
        $this->assertSame($third->id, $versions[0]['artifact']->id);
        $this->assertSame($second->id, $versions[1]['artifact']->id);
        $this->assertSame($first->id, $versions[2]['artifact']->id);

        $this->get(route('backup-artifacts.versions', $third))->assertOk()
            ->assertSee('Backups')->assertSee('ip address 192.0.2.3')
            ->assertSee('ip address 192.0.2.2')->assertDontSee('ip address 192.0.2.1')
            ->assertSee('config-versions-diff__line--added')->assertSee('config-versions-diff__line--removed');
        $this->get(route('backup-artifacts.versions', [$third, 'version' => $second->id]))->assertOk()
            ->assertSee('ip address 192.0.2.2')->assertSee('ip address 192.0.2.1')
            ->assertDontSee('ip address 192.0.2.3');
        $this->assertFileExists($this->root.'/'.$first->relative_path);
    }

    public function test_ssh_comparison_highlights_changes_and_reports_identical_backups(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source('ssh_pull');
        $this->artifact($source, '2026-10-02 10:00:00', "sysname old\n");
        $changed = $this->artifact($source, '2026-10-02 12:00:00', "sysname new\n");
        $same = $this->artifact($source, '2026-10-02 14:00:00', "sysname new\n");

        $this->get(route('backup-artifacts.versions', [$same, 'version' => $changed->id]))->assertOk()
            ->assertSee('config-versions-diff__line--added">+sysname new', false)
            ->assertSee('config-versions-diff__line--removed">-sysname old', false);
        $this->get(route('backup-artifacts.versions', $same))->assertOk()
            ->assertSee('Sem alterações de configuração entre os backups')
            ->assertDontSee('config-versions-diff__line--added');
    }

    public function test_readable_mikrotik_and_zte_backups_show_both_dates_and_differences(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source('ssh_pull');
        $source->device->update(['vendor' => 'MikroTik']);
        $previous = $this->artifact($source, '2026-10-02 10:00:00', "/system identity set name=old\n");
        $selected = $this->artifact($source, '2026-10-03 10:00:00', "/system identity set name=new\n");
        foreach ([$previous, $selected] as $artifact) {
            $artifact->original_filename = 'router-'.$artifact->id.'.rsc';
            $artifact->save();
        }

        $route = route('backup-artifacts.versions', $selected);
        $this->get($route)->assertOk()
            ->assertSee('config-versions-panes')
            ->assertSee('Data anterior')->assertSee('Data selecionada')
            ->assertSee('Diferenças entre as datas')
            ->assertSee('/system identity set name=old')
            ->assertSee('/system identity set name=new');

        $source->device->update(['vendor' => 'ZTE']);
        $this->get($route)->assertOk()
            ->assertSee('config-versions-panes')
            ->assertSee('Diferenças entre as datas');
    }

    public function test_mikrotik_export_time_alone_is_not_reported_as_configuration_change(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source('ssh_pull');
        $source->device->update(['vendor' => 'MikroTik']);
        $first = $this->artifact($source, '2026-12-22 05:00:00', "# 2026-12-22 02:00:02 by RouterOS 7.23.8\n/system identity set name=router\n");
        $second = $this->artifact($source, '2026-12-23 05:00:00', "# 2026-12-23 02:00:05 by RouterOS 7.23.8\n/system identity set name=router\n");
        $service = app(ConfigurationVersions::class);

        $difference = $service->diff($first, $second);
        $this->assertFalse($difference['changed']);
        $this->assertTrue($difference['ignored_capture_timestamp']);
        $this->get(route('backup-artifacts.versions', $second))->assertOk()
            ->assertSee('Sem alterações de configuração entre os backups')
            ->assertDontSee('O backup foi gerado em outro horário')
            ->assertSee('2026-12-22 02:00:02')
            ->assertSee('2026-12-23 02:00:05');

        $third = $this->artifact($source, '2026-12-24 05:00:00', "# 2026-12-24 02:00:05 by RouterOS 7.23.9\n/system identity set name=router\n");
        $this->assertTrue($service->diff($second, $third)['changed']);
    }

    public function test_fiberhome_generated_times_are_ignored_but_configuration_changes_remain_visible(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source();
        $source->device->update(['vendor' => 'FiberHome', 'platform' => 'olt']);
        $first = $this->artifact($source, '2026-12-22 05:00:00', "!complieTime:Dec 22 2026 02:00:00\ninterface old\n!@@@@save time:2026-12-22 02:00:00\n");
        $second = $this->artifact($source, '2026-12-23 05:00:00', "!complieTime:Dec 23 2026 02:00:00\ninterface old\n!@@@@save time:2026-12-23 02:00:00");
        $service = app(ConfigurationVersions::class);

        $difference = $service->diff($first, $second);
        $this->assertFalse($difference['changed']);
        $this->assertTrue($difference['ignored_capture_timestamp']);
        $this->get(route('backup-artifacts.versions', $second))->assertOk()
            ->assertSee('Sem alterações de configuração entre os backups');

        $third = $this->artifact($source, '2026-12-24 05:00:00', "!complieTime:Dec 24 2026 02:00:00\ninterface new\n!@@@@save time:2026-12-24 02:00:00\n");
        $this->assertTrue($service->diff($second, $third)['changed']);
    }

    public function test_huawei_database_files_do_not_interrupt_text_configuration_comparison(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source();
        $oldText = $this->artifact($source, '2026-10-02 01:00:00', "sysname old\n");
        $oldDatabase = $this->artifact($source, '2026-10-02 05:00:00', "DBv2\0old");
        $newText = $this->artifact($source, '2026-10-03 01:00:00', "sysname new\n");
        $newDatabase = $this->artifact($source, '2026-10-03 05:00:00', "DBv2\0new");
        foreach ([$oldDatabase, $newDatabase] as $database) {
            $database->original_filename = 'DB_OLT_'.$database->id.'.dat';
            $database->save();
        }

        $service = app(ConfigurationVersions::class);
        $this->assertSame([$newText->id, $oldText->id], $service->forArtifact($newText)->pluck('artifact.id')->all());
        $this->assertSame([$newDatabase->id, $oldDatabase->id], $service->forArtifact($newDatabase)->pluck('artifact.id')->all());
        $this->assertNull($service->diff($oldDatabase, $newDatabase));

        $this->get(route('backup-artifacts.versions', $newDatabase))->assertOk()
            ->assertSee('Arquivo de dados da OLT')
            ->assertSee('Comparar configurações em texto')
            ->assertSee(route('backup-artifacts.versions', $newText))
            ->assertDontSee('Comparação de texto indisponível');
        $this->get(route('backup-artifacts.versions', $newText))->assertOk()
            ->assertSee('sysname old')->assertSee('sysname new')
            ->assertDontSee('Arquivo de dados da OLT');

        $source->device->update(['platform' => 'olt']);
        $this->get(route('backup-artifacts.versions', $newDatabase))
            ->assertRedirect(route('backup-artifacts.versions', $newText));
        $this->get(route('backup-artifacts.versions', $newText))->assertOk()
            ->assertSee('config-versions-panes')
            ->assertSee('Data anterior')
            ->assertSee('Data selecionada')
            ->assertSee('Diferenças entre as datas')
            ->assertSee('config-versions-diff__line--added');
    }

    public function test_guest_cannot_read_configuration_differences(): void
    {
        $artifact = $this->artifact($this->source(), '2026-10-02 10:00:00', "secret-value\n");

        $this->get(route('backup-artifacts.versions', $artifact))->assertRedirect('/login');
    }

    public function test_huawei_zip_with_one_config_file_can_be_compared(): void
    {
        $source = $this->source();
        $first = $this->artifact($source, '2026-10-02 10:00:00', "sysname old\n");
        $second = $this->artifact($source, '2026-10-02 12:00:00', "temporary\n");
        $path = $this->root.'/'.$second->relative_path;
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path, \ZipArchive::OVERWRITE | \ZipArchive::CREATE));
        $this->assertTrue($zip->addFromString('configuration.cfg', "sysname new\n"));
        $this->assertTrue($zip->close());
        $second->original_filename = 'huawei.zip';
        $second->size_bytes = filesize($path);
        $second->sha256 = hash_file('sha256', $path);
        $second->save();

        $this->assertSame('valid', app(ArtifactStorage::class)->verify($first)['result']);
        $this->assertSame('valid', app(ArtifactStorage::class)->verify($second)['result']);
        $inspection = new \ZipArchive;
        $this->assertTrue($inspection->open($path, \ZipArchive::RDONLY));
        $this->assertSame(1, $inspection->numFiles);
        $this->assertSame("sysname new\n", $inspection->getFromIndex(0));
        $inspection->close();
        $difference = app(ConfigurationVersions::class)->diff($first, $second);
        $this->assertTrue($difference['changed']);
        $this->assertStringContainsString('+sysname new', $difference['text']);
        $this->assertStringContainsString('-sysname old', $difference['text']);
    }

    public function test_huawei_vrp_zips_with_terminal_nul_can_be_compared_but_embedded_nul_cannot(): void
    {
        $source = $this->source();
        $first = $this->artifact($source, '2026-10-02 10:00:00', "temporary\n");
        $second = $this->artifact($source, '2026-10-02 12:00:00', "temporary\n");
        $invalid = $this->artifact($source, '2026-10-02 14:00:00', "temporary\n");

        foreach ([[$first, "sysname old\n\0"], [$second, "sysname new\n\0"], [$invalid, "sysname bad\0middle\n"]] as [$artifact, $content]) {
            $path = $this->root.'/'.$artifact->relative_path;
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path, \ZipArchive::OVERWRITE | \ZipArchive::CREATE));
            $this->assertTrue($zip->addFromString('vrpcfg.cfg', $content));
            $this->assertTrue($zip->close());
            $artifact->update([
                'original_filename' => 'switch-varan.zip',
                'size_bytes' => filesize($path),
                'sha256' => hash_file('sha256', $path),
            ]);
            $this->assertSame('valid', app(ArtifactStorage::class)->verify($artifact)['result']);
        }

        $service = app(ConfigurationVersions::class);
        $difference = $service->diff($first, $second);
        $this->assertTrue($difference['changed']);
        $this->assertSame("sysname old\n", $difference['before']);
        $this->assertSame("sysname new\n", $difference['after']);
        $this->assertStringContainsString('-sysname old', $difference['text']);
        $this->assertStringContainsString('+sysname new', $difference['text']);
        $this->assertNull($service->diff($second, $invalid));
    }

    public function test_zte_c600_zip_compares_text_dat_and_ignores_auxiliary_file(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source();
        $source->device->update(['vendor' => 'ZTE', 'platform' => 'olt', 'model' => 'ZXA10 C600']);
        $first = $this->artifact($source, '2026-12-23 01:00:00', "temporary\n");
        $second = $this->artifact($source, '2026-12-24 01:00:00', "temporary\n");
        $third = $this->artifact($source, '2026-12-25 01:00:00', "temporary\n");

        foreach ([[$first, 'old', 'Wed Dec 23 2026'], [$second, 'new', 'Thu Dec 24 2026'], [$third, 'new', 'Fri Dec 25 2026']] as [$artifact, $name, $date]) {
            $path = $this->root.'/'.$artifact->relative_path;
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path, \ZipArchive::OVERWRITE | \ZipArchive::CREATE));
            $this->assertTrue($zip->addFromString('startrun_tmp.dat', "!<mim>\n++configsave 2 01:00:17 $date\n!</mim>\nhostname OLT-$name\n"));
            $this->assertTrue($zip->addFromString('_YCONVERTOR_TREE.TXT.zip', 'auxiliary'));
            $this->assertTrue($zip->close());
            $artifact->update([
                'original_filename' => 'OLT-CENTRO_'.$artifact->id.'.zip',
                'size_bytes' => filesize($path),
                'sha256' => hash_file('sha256', $path),
            ]);
            $this->assertSame('valid', app(ArtifactStorage::class)->verify($artifact)['result']);
        }

        $service = app(ConfigurationVersions::class);
        $this->assertSame([$third->id, $second->id, $first->id], $service->forArtifact($third)->pluck('artifact.id')->all());
        $difference = $service->diff($first, $second);
        $this->assertTrue($difference['changed']);
        $this->assertStringContainsString('-hostname OLT-old', $difference['text']);
        $this->assertStringContainsString('+hostname OLT-new', $difference['text']);
        $this->assertStringNotContainsString('-++configsave', $difference['text']);
        $this->assertStringNotContainsString('+++configsave', $difference['text']);

        $unchanged = $service->diff($second, $third);
        $this->assertFalse($unchanged['changed']);
        $this->assertTrue($unchanged['ignored_capture_timestamp']);
        $this->assertStringContainsString('Thu Dec 24 2026', $unchanged['before']);
        $this->assertStringContainsString('Fri Dec 25 2026', $unchanged['after']);
        $this->get(route('backup-artifacts.versions', $third))->assertOk()
            ->assertSee('config-versions-panes')
            ->assertSee('Sem alterações de configuração entre os backups')
            ->assertDontSee('Comparação de texto indisponível');
    }

    public function test_zte_c320_timestamp_write_is_ignored_but_configuration_changes_remain(): void
    {
        $source = $this->source();
        $source->device->update(['vendor' => 'ZTE', 'platform' => 'olt', 'model' => 'C320']);
        $first = $this->artifact($source, '2026-12-22 01:00:00', "olleh\ntimestamp_write: 00:29:58 12/22/2026\nconfig-version 2.1\nhostname OLT-SAO-BENTO\n");
        $second = $this->artifact($source, '2026-12-23 01:00:00', "olleh\ntimestamp_write: 00:29:58 12/23/2026\nconfig-version 2.1\nhostname OLT-SAO-BENTO\n");
        $third = $this->artifact($source, '2026-12-24 01:00:00', "olleh\ntimestamp_write: 00:29:58 dec 24 2026\nconfig-version 2.1\nhostname OLT-ALTERADA\n");

        $service = app(ConfigurationVersions::class);
        $unchanged = $service->diff($first, $second);
        $this->assertFalse($unchanged['changed']);
        $this->assertTrue($unchanged['ignored_capture_timestamp']);
        $this->assertStringContainsString('12/22/2026', $unchanged['before']);
        $this->assertStringContainsString('12/23/2026', $unchanged['after']);

        $changed = $service->diff($second, $third);
        $this->assertTrue($changed['changed']);
        $this->assertStringContainsString('-hostname OLT-SAO-BENTO', $changed['text']);
        $this->assertStringContainsString('+hostname OLT-ALTERADA', $changed['text']);
        $this->assertStringNotContainsString('-timestamp_write:', $changed['text']);
        $this->assertStringNotContainsString('+timestamp_write:', $changed['text']);
    }

    public function test_zte_c350m_history_compares_matching_files_and_opens_full_configuration(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source();
        $source->device->update(['vendor' => 'ZTE', 'platform' => 'olt', 'model' => 'C350M']);
        $days = [];

        foreach (['2026-12-23 01:00:00', '2026-12-24 01:00:00'] as $dayIndex => $at) {
            $files = [];
            foreach (['startrun.dat', 'startrun.sav', 'patch.cfg'] as $filename) {
                $content = $filename === 'patch.cfg'
                    ? "package active patch-1\n"
                    : "olleh\nhostname OLT-".($dayIndex === 0 ? 'old' : 'new')."\n";
                $artifact = $this->artifact($source, $at, $content);
                $artifact->update(['original_filename' => $filename]);
                $artifact->backupExecution->update(['received_at' => CarbonImmutable::parse($at, 'UTC')]);
                $files[$filename] = $artifact->fresh();
            }
            $days[] = $files;
        }

        [$before, $after] = $days;
        $service = app(ConfigurationVersions::class);
        $this->assertSame([$after['startrun.sav']->id, $before['startrun.sav']->id],
            $service->forArtifact($after['startrun.sav'])->pluck('artifact.id')->all());
        $this->assertSame([$after['patch.cfg']->id, $before['patch.cfg']->id],
            $service->forArtifact($after['patch.cfg'])->pluck('artifact.id')->all());
        $this->assertFalse($service->isDatabaseFile($after['startrun.dat']));
        $this->assertStringContainsString('+hostname OLT-new',
            $service->diff($before['startrun.sav'], $after['startrun.sav'])['text']);
        $this->get(route('backup-artifacts.versions', $after['patch.cfg']))
            ->assertRedirect(route('backup-artifacts.versions', $after['startrun.sav']));
        $this->get(route('backup-artifacts.versions', $after['startrun.dat']))
            ->assertRedirect(route('backup-artifacts.versions', $after['startrun.sav']));
        $this->get(route('backup-artifacts.versions', $after['startrun.sav']))->assertOk()
            ->assertSee('hostname OLT-old')->assertSee('hostname OLT-new')
            ->assertDontSee('package active patch-1');
    }

    public function test_huawei_text_named_zip_is_compared_with_cfg_and_txt_while_temporary_upload_is_skipped(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $source = $this->source();
        $source->device->update(['platform' => 'olt']);
        $cfg = $this->artifact($source, '2026-10-02 10:00:00', "sysname old\n");
        $cfg->update(['original_filename' => 'olt.cfg']);
        $temporary = $this->artifact($source, '2026-10-02 11:00:00', "DBv2\0data");
        $temporary->update(['original_filename' => '.pureftpd-upload.test']);
        $namedZip = $this->artifact($source, '2026-10-02 12:00:00', "sysname middle\n");
        $namedZip->update(['original_filename' => 'dados9.zip']);
        $txt = $this->artifact($source, '2026-10-02 14:00:00', "sysname new\n");
        $txt->update(['original_filename' => 'CONFIGURATION_olt.txt']);

        $service = app(ConfigurationVersions::class);
        $this->assertSame([$txt->id, $namedZip->id, $cfg->id], $service->forArtifact($txt)->pluck('artifact.id')->all());
        $this->assertStringContainsString('sysname middle', $service->diff($cfg, $namedZip)['text']);
        $this->assertStringContainsString('sysname new', $service->diff($namedZip, $txt)['text']);
        $this->get(route('backup-artifacts.versions', $txt))->assertOk()
            ->assertSee('sysname middle')->assertSee('sysname new')
            ->assertDontSee('Comparação de texto indisponível');

        $binaryZip = $this->artifact($source, '2026-10-02 16:00:00', "PK\0\x01binary");
        $binaryZip->update(['original_filename' => 'invalid.zip']);
        $this->assertNull($service->diff($txt, $binaryZip));
    }
}
