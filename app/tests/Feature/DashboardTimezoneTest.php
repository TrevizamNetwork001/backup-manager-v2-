<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\FtpAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\DeviceBackupHealth;
use App\Services\InstanceTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTimezoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_lists_overdue_backups_from_device_health(): void
    {
        $health = $this->mock(DeviceBackupHealth::class);
        $health->shouldReceive('failedDeviceCount')->once()->andReturn(0);
        $health->shouldReceive('rows')->once()->andReturn([
            ['device_id' => 18, 'name' => 'OLT atrasada', 'policy_names' => ['FTP Geral'],
                'reason' => 'ftp_backup_delayed', 'status' => 'warning',
                'last_success_at' => '2026-12-15 16:00:00', 'last_ftp_success_at' => '2026-12-15 16:00:00'],
            ['device_id' => 19, 'name' => 'Equipamento em dia', 'policy_names' => ['Huawei SSH'],
                'reason' => 'recent_success', 'status' => 'healthy',
                'last_success_at' => '2026-12-16 16:00:00', 'last_ftp_success_at' => null],
        ]);

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertOk()
            ->assertSee('Backups em atraso (1)')
            ->assertSee('OLT atrasada')
            ->assertSee('FTP Geral')
            ->assertSee('Atrasado')
            ->assertSee(route('backup-executions.index', ['device_id' => 18]))
            ->assertDontSee('Equipamento em dia');
    }

    public function test_dashboard_hides_overdue_panel_when_there_are_no_delays(): void
    {
        $health = $this->mock(DeviceBackupHealth::class);
        $health->shouldReceive('failedDeviceCount')->once()->andReturn(0);
        $health->shouldReceive('rows')->once()->andReturn([]);

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertOk()
            ->assertDontSee('Backups em atraso')
            ->assertDontSee('Nenhum backup em atraso no momento.')
            ->assertSee('Últimas execuções');
    }

    public function test_dashboard_date_uses_portuguese_and_instance_timezone(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-26 01:32:00', 'UTC'));

        try {
            $this->actingAs(User::factory()->admin()->create());
            $this->get(route('dashboard'))->assertOk()
                ->assertSee('Sexta-feira, 25 de setembro de 2026')
                ->assertSee('22:32');

            DB::table('application_settings')->where('id', 1)->update(['timezone' => 'UTC']);
            // InstanceTimezone is now a per-request singleton (FEATURES-FINAL-1
            // N+1 fix) — a real second HTTP request would get a fresh instance
            // automatically; simulating that here since this test reuses one
            // container across two $this->get() calls.
            $this->app->forgetInstance(InstanceTimezone::class);
            $this->get(route('dashboard'))->assertOk()
                ->assertSee('Sábado, 26 de setembro de 2026')
                ->assertSee('01:32');
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_dashboard_displays_recent_ftp_file_sizes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $account = new FtpAccount([
            'account_uuid' => (string) Str::uuid(),
            'purpose' => 'file_server',
            'home_layout' => 'account',
            'username' => 'files_test',
            'is_active' => true,
        ]);
        $account->secret = 'ValidPassword123!';
        $account->save();

        foreach ([1258291, 0, null] as $index => $bytes) {
            DB::table('ftp_received_files')->insert([
                'ftp_account_id' => $account->id,
                'claim_token' => str_repeat((string) ($index + 1), 32),
                'original_filename' => 'arquivo-'.$index.'.bin',
                'size_bytes' => $bytes,
                'status' => 'stored',
                'received_at' => now()->subMinutes($index),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('Tamanho')
            ->assertSee('1,2 MB')
            ->assertSee('0 B')
            ->assertSee('class="size-cell">—</td>', false);
    }

    public function test_dashboard_hides_zte_patch_oam_text_receipts_before_limiting_recent_files(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'OLT ZTE', 'management_ip' => '192.0.2.10',
            'vendor' => 'ZTE', 'platform' => 'olt', 'is_active' => true]);
        $account = new FtpAccount(['device_id' => $device->id, 'account_uuid' => (string) Str::uuid(),
            'purpose' => 'backup', 'home_layout' => 'account', 'username' => 'zte_dashboard', 'is_active' => true]);
        $account->secret = 'ValidPassword123!';
        $account->save();

        foreach (['startrun.dat', 'startrun.sav', 'patch.cfg', 'other.txt', 'cfg_patchCfgForOam.txt', 'cfg_patchcfgforoam.txt'] as $index => $filename) {
            $quarantined = str_ends_with($filename, '.txt');
            DB::table('ftp_received_files')->insert([
                'ftp_account_id' => $account->id, 'claim_token' => bin2hex(random_bytes(16)),
                'original_filename' => $filename, 'size_bytes' => $quarantined ? 2 : 1024,
                'status' => $quarantined ? 'quarantined' : 'stored',
                'error_code' => $quarantined ? 'invalid_file' : null,
                'received_at' => now()->subMinutes(6 - $index), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('startrun.dat')
            ->assertSee('startrun.sav')
            ->assertSee('patch.cfg')
            ->assertSee('other.txt')
            ->assertDontSee('cfg_patchCfgForOam.txt')
            ->assertDontSee('cfg_patchcfgforoam.txt');
        $this->assertDatabaseCount('ftp_received_files', 6);
    }
}
