<?php

namespace Tests\Feature;

use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Credential;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditEvents;
use App\Services\DeviceBackupHealth;
use App\Services\EngineHealth;
use App\Services\FtpAlertSources;
use App\Services\FtpAuthFailures;
use App\Services\InstanceTimezone;
use App\Services\NotificationManager;
use App\Services\NotificationSettings;
use App\Services\NotificationSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '123456789:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

    private function configure(array $extra = []): void
    {
        app(NotificationSettings::class)->save(array_merge(['enabled' => true, 'chat_id' => '-100123'], $extra), self::TOKEN);
    }

    private function fakeConditions(array $conditions): NotificationManager
    {
        $manager = \Mockery::mock(NotificationManager::class, [
            app(NotificationSettings::class), app(EngineHealth::class),
            app(DeviceBackupHealth::class), app(InstanceTimezone::class),
            app(NotificationSummary::class), app(FtpAuthFailures::class),
            app(FtpAlertSources::class),
        ])->makePartial();
        $manager->shouldReceive('conditions')->andReturnUsing(fn () => $conditions);

        return $manager;
    }

    public function test_retired_queue_alert_is_cleared_without_a_recovery_message(): void
    {
        $this->configure();
        DB::table('notification_states')->insert([
            'condition_key' => 'system:queue_backlog', 'active' => true,
            'reason' => 'queue_backlog', 'label' => 'Fila de backups acumulada',
            'last_notified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('notification_queue')->insert([
            'kind' => 'alert', 'condition_key' => 'system:queue_backlog',
            'severity' => 'warning', 'title' => 'Fila de backups acumulada',
            'body' => '', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0, $this->fakeConditions([])->evaluate());
        $this->assertDatabaseHas('notification_states', [
            'condition_key' => 'system:queue_backlog', 'active' => false,
        ]);
        $this->assertDatabaseMissing('notification_queue', [
            'condition_key' => 'system:queue_backlog', 'kind' => 'recovery',
        ]);
        $this->assertDatabaseHas('notification_queue', [
            'condition_key' => 'system:queue_backlog', 'status' => 'cancelled',
        ]);
    }

    public function test_old_individual_mega_failure_notice_is_cancelled(): void
    {
        $this->configure();
        DB::table('notification_queue')->insert([
            'kind' => 'alert', 'condition_key' => 'mega-backup-failed',
            'severity' => 'warning', 'title' => 'Cópia para o MEGA não concluída',
            'body' => '', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0, $this->fakeConditions([])->evaluate());
        $this->assertDatabaseHas('notification_queue', [
            'condition_key' => 'mega-backup-failed', 'status' => 'cancelled',
        ]);
    }

    public function test_retention_notice_explains_a_successful_cleanup_without_implying_a_failure(): void
    {
        $this->configure();
        app(AuditEvents::class)->record('backup_retention.completed', 'system', null,
            'Retenção', 'success', ['mode' => 'apply', 'deleted' => 10, 'errors' => 0]);

        $this->assertSame(1, app(NotificationManager::class)->retentionNotices());
        $notice = DB::table('notification_queue')->where('kind', 'notice')->first();
        $this->assertSame('🧹 Limpeza de backups concluída', $notice->title);
        $this->assertStringContainsString('10 backups antigos foram removidos', $notice->body);
        $this->assertStringContainsString('Nenhuma ação é necessária.', $notice->body);
    }

    public function test_delayed_backup_alert_shows_last_valid_backup_or_none(): void
    {
        $health = \Mockery::mock(DeviceBackupHealth::class)->makePartial();
        $health->shouldReceive('rows')->andReturn([
            ['device_id' => 1, 'name' => 'OLT A', 'status' => 'warning', 'reason' => 'backup_delayed',
                'created_at' => now()->subDays(3)->toDateTimeString(),
                'last_success_at' => '2026-12-16 04:00:00', 'last_ftp_success_at' => null],
            ['device_id' => 2, 'name' => 'OLT B', 'status' => 'warning', 'reason' => 'backup_delayed',
                'created_at' => now()->subDays(3)->toDateTimeString(),
                'last_success_at' => null, 'last_ftp_success_at' => null],
        ]);
        $this->app->instance(DeviceBackupHealth::class, $health);

        $conditions = app(NotificationManager::class)->conditions();
        $this->assertSame('💾 Backup atrasado: OLT A', $conditions['device:1']['label']);
        $this->assertStringContainsString('16/12/2026 01:00', $conditions['device:1']['detail']);
        $this->assertStringContainsString('nenhum registrado', $conditions['device:2']['detail']);
    }

    public function test_device_recovery_shows_the_last_valid_backup(): void
    {
        $this->configure();
        $health = \Mockery::mock(DeviceBackupHealth::class)->makePartial();
        $health->shouldReceive('rows')->andReturn([
            ['device_id' => 1, 'last_success_at' => '2026-12-18 04:00:00',
                'last_ftp_success_at' => null],
        ]);
        $this->app->instance(DeviceBackupHealth::class, $health);
        DB::table('notification_states')->insert([
            'condition_key' => 'device:1', 'active' => true,
            'reason' => 'latest_backup_failed', 'label' => '💾 Falha no último backup: OLT A',
            'last_notified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(1, $this->fakeConditions([])->evaluate());
        $recovery = DB::table('notification_queue')->where('kind', 'recovery')->first();
        $this->assertSame('💾 Backup normalizado: OLT A', $recovery->title);
        $this->assertStringContainsString('Último backup válido: 18/12/2026 01:00', $recovery->body);
    }

    public function test_resource_alerts_show_the_actual_usage(): void
    {
        $health = \Mockery::mock(EngineHealth::class)->makePartial();
        $health->shouldReceive('report')->andReturn([
            'alerts' => ['memory_warning', 'storage_critical'],
            'checks' => [
                ['check' => 'memory', 'metadata' => ['used_percent' => 91.4]],
                ['check' => 'storage', 'metadata' => ['used_percent' => 92.1]],
            ],
        ]);
        $this->app->instance(EngineHealth::class, $health);

        $conditions = app(NotificationManager::class)->conditions();
        $this->assertSame('Uso atual: 91,4%.', $conditions['system:memory_warning']['detail']);
        $this->assertSame('Uso atual: 92,1%.', $conditions['system:storage_critical']['detail']);
    }

    public function test_alert_categories_start_enabled_and_can_be_disabled_in_the_panel(): void
    {
        $this->assertTrue(app(NotificationSettings::class)->allows('mega'));
        $this->assertTrue(app(NotificationSettings::class)->allows('resources'));
        $this->actingAs(User::factory()->admin()->create());
        $this->put(route('settings.notifications.update'), [
            'enabled' => 1, 'bot_token' => self::TOKEN, 'chat_id' => '-100123',
            'cooldown_minutes' => 60, 'maintenance_start' => '22:00', 'maintenance_end' => '06:00',
            'alerts_devices_enabled' => 0, 'alerts_mega_enabled' => 0,
        ])->assertRedirect();

        $this->assertFalse(app(NotificationSettings::class)->allows('devices'));
        $this->assertFalse(app(NotificationSettings::class)->allows('mega'));
        $this->assertTrue(app(NotificationSettings::class)->allows('resources'));
        $this->get(route('settings.notifications.edit'))->assertOk()
            ->assertSee('Quais avisos enviar')->assertSee('Memória e');

        DB::table('notification_queue')->insert([
            'kind' => 'notice', 'condition_key' => 'mega:batch:1:start', 'severity' => 'info',
            'title' => 'Envio iniciado', 'body' => '', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('notification_states')->insert([
            'condition_key' => 'device:1', 'active' => true, 'reason' => 'backup_delayed',
            'label' => 'Backup atrasado: Teste', 'last_notified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(NotificationManager::class)->evaluate();
        $this->assertDatabaseHas('notification_queue', [
            'condition_key' => 'mega:batch:1:start', 'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('notification_states', ['condition_key' => 'device:1', 'active' => false]);
        $this->assertDatabaseMissing('notification_queue', ['condition_key' => 'device:1', 'kind' => 'recovery']);
    }

    public function test_empty_daily_summary_omits_zero_problem_lines(): void
    {
        [, $body] = app(NotificationSummary::class)->build('daily', app(InstanceTimezone::class)->localNow());
        $this->assertStringContainsString('Backups concluídos: 0', $body);
        foreach (['Falhas: 0', 'Arquivos FTP rejeitados: 0', 'Backups removidos por retenção: 0',
            'Equipamentos que precisam de atenção agora: 0'] as $line) {
            $this->assertStringNotContainsString($line, $body);
        }
    }

    public function test_new_device_has_24_hours_to_complete_first_backup_before_telegram_alerts(): void
    {
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'OLT em homologação',
            'management_ip' => '192.0.2.20', 'vendor' => 'Huawei', 'platform' => 'olt',
            'expected_ftp_interval_hours' => 24, 'is_active' => true]);
        $credential = new Credential(['device_id' => $device->id, 'name' => 'Teste',
            'type' => 'ssh', 'username' => 'backup', 'is_active' => true]);
        $credential->secret = 'synthetic-password';
        $credential->save();
        $sshPolicy = BackupPolicy::create(['name' => 'SSH teste', 'method' => 'ssh_pull',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        $ftpPolicy = BackupPolicy::create(['name' => 'FTP teste', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        $ssh = DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $sshPolicy->id,
            'credential_id' => $credential->id, 'is_active' => true]);
        $ftp = DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $ftpPolicy->id,
            'credential_id' => $credential->id, 'is_active' => true]);
        $key = 'device:'.$device->id;
        $manager = app(NotificationManager::class);

        $this->assertArrayNotHasKey($key, $manager->conditions());
        BackupExecution::create(['device_backup_policy_id' => $ssh->id, 'backup_policy_id' => $sshPolicy->id,
            'device_id' => $device->id, 'credential_id' => $credential->id,
            'origin' => 'manual', 'status' => 'failed', 'attempt' => 1]);
        $this->assertArrayNotHasKey($key, $manager->conditions(), 'teste com falha durante preparação');
        DB::table('notification_states')->insert(['condition_key' => $key, 'active' => true,
            'reason' => 'latest_backup_failed', 'label' => 'Backup com problema: OLT em homologação',
            'last_notified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $manager->evaluate();
        $this->assertDatabaseHas('notification_states', ['condition_key' => $key, 'active' => false]);
        $this->assertDatabaseMissing('notification_queue', ['condition_key' => $key, 'kind' => 'recovery']);

        BackupExecution::create(['device_backup_policy_id' => $ssh->id, 'backup_policy_id' => $sshPolicy->id,
            'device_id' => $device->id, 'credential_id' => $credential->id,
            'origin' => 'manual', 'status' => 'succeeded', 'attempt' => 1]);
        $this->assertArrayNotHasKey($key, $manager->conditions(), 'FTP ainda sem primeiro recebimento');

        DB::table('devices')->where('id', $device->id)->update(['created_at' => now()->subHours(25)]);
        $this->assertSame('ftp_never_received', $manager->conditions()[$key]['reason']);

        DB::table('devices')->where('id', $device->id)->update(['created_at' => now()]);
        BackupExecution::create(['device_backup_policy_id' => $ftp->id, 'backup_policy_id' => $ftpPolicy->id,
            'device_id' => $device->id, 'credential_id' => $credential->id,
            'origin' => 'ftp_received', 'status' => 'succeeded', 'attempt' => 1]);
        BackupExecution::create(['device_backup_policy_id' => $ssh->id, 'backup_policy_id' => $sshPolicy->id,
            'device_id' => $device->id, 'credential_id' => $credential->id,
            'origin' => 'manual', 'status' => 'failed', 'attempt' => 1]);
        $this->assertSame('latest_backup_failed', $manager->conditions()[$key]['reason'],
            'falha após primeiro backup não espera 24 horas');
    }

    public function test_token_is_stored_encrypted_and_never_rendered(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->put(route('settings.notifications.update'), [
            'enabled' => 1, 'bot_token' => self::TOKEN, 'chat_id' => '-100123', 'cooldown_minutes' => 60,
            'maintenance_start' => '22:00', 'maintenance_end' => '06:00',
        ])->assertRedirect();

        $stored = DB::table('notification_settings')->value('bot_token');
        $this->assertNotSame(self::TOKEN, $stored);
        $this->assertSame(self::TOKEN, app(NotificationSettings::class)->token());
        $this->get(route('settings.notifications.edit'))->assertOk()->assertDontSee(self::TOKEN)
            ->assertSee('••••••••••••••••')->assertSee('Token configurado');
        $this->assertStringNotContainsString(self::TOKEN, DB::table('audit_events')->pluck('metadata')->implode(''));
    }

    public function test_admin_can_reveal_token_audited_and_viewer_cannot(): void
    {
        $this->configure();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson(route('settings.notifications.token.reveal'))
            ->assertOk()->assertJson(['token' => self::TOKEN])->assertHeader('Cache-Control');
        $this->assertDatabaseHas('audit_events', ['action' => 'notifications.token_revealed']);
        $this->assertStringNotContainsString(self::TOKEN, DB::table('audit_events')->pluck('metadata')->implode(''));

        $this->actingAs(User::factory()->viewer()->create());
        $this->postJson(route('settings.notifications.token.reveal'))->assertForbidden();
    }

    public function test_cannot_enable_without_token_and_viewer_cannot_change(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->put(route('settings.notifications.update'), [
            'enabled' => 1, 'cooldown_minutes' => 60, 'maintenance_start' => '22:00', 'maintenance_end' => '06:00',
        ])->assertSessionHasErrors('enabled');

        $this->actingAs(User::factory()->viewer()->create());
        $this->put(route('settings.notifications.update'), [
            'cooldown_minutes' => 60, 'maintenance_start' => '22:00', 'maintenance_end' => '06:00',
        ])->assertForbidden();
    }

    public function test_alert_cooldown_and_recovery_cycle(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure(['cooldown_minutes' => 60]);
        $condition = ['system:engine_down' => ['label' => 'Motor parado', 'severity' => 'critical', 'reason' => 'engine_down', 'detail' => '']];

        $manager = $this->fakeConditions($condition);
        $this->assertSame(1, $manager->run()['queued']);
        $this->assertSame(0, $manager->run()['queued'], 'cooldown suppresses repeats');

        $this->travel(61)->minutes();
        $this->assertSame(1, $manager->run()['queued'], 're-alert after cooldown');

        $recovered = $this->fakeConditions([]);
        $this->assertSame(1, $recovered->run()['queued']);
        $this->assertSame(0, $recovered->run()['queued']);
        $this->assertDatabaseHas('notification_queue', ['kind' => 'recovery', 'status' => 'sent']);
        Http::assertSent(fn ($r) => str_contains($r['text'], 'Normalizado') && $r['parse_mode'] === 'HTML');
    }

    public function test_three_or_more_new_alerts_are_grouped_and_recovered_as_one(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure();
        $conditions = [];
        foreach ([1, 2, 3, 4] as $id) {
            $conditions["device:{$id}"] = ['label' => "Backup com problema: EQ{$id}", 'severity' => 'critical', 'reason' => 'ftp_backup_stale', 'detail' => 'Envio FTP muito atrasado.'];
        }
        $this->assertSame(1, $this->fakeConditions($conditions)->run()['queued']);
        $this->assertDatabaseHas('notification_queue', ['title' => '4 alertas novos', 'severity' => 'critical']);
        $this->assertSame(4, DB::table('notification_states')->where('active', true)->count());
        $this->assertSame(0, $this->fakeConditions($conditions)->run()['queued'], 'cooldown still applies per condition');

        $this->assertSame(1, $this->fakeConditions([])->run()['queued']);
        $this->assertDatabaseHas('notification_queue', ['title' => '4 condições normalizadas']);
    }

    public function test_two_new_alerts_stay_individual(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure();
        $conditions = [
            'device:1' => ['label' => 'A', 'severity' => 'warning', 'reason' => 'x', 'detail' => ''],
            'device:2' => ['label' => 'B', 'severity' => 'warning', 'reason' => 'x', 'detail' => ''],
        ];
        $this->assertSame(2, $this->fakeConditions($conditions)->run()['queued']);
    }

    public function test_maintenance_window_defers_warnings_but_not_critical(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure(['maintenance_enabled' => true, 'maintenance_start' => '00:00', 'maintenance_end' => '23:59']);
        $manager = $this->fakeConditions([
            'device:1' => ['label' => 'Backup com problema: A', 'severity' => 'warning', 'reason' => 'backup_delayed', 'detail' => 'x'],
            'system:engine_down' => ['label' => 'Motor parado', 'severity' => 'critical', 'reason' => 'engine_down', 'detail' => ''],
        ]);
        $this->assertSame(1, $manager->run()['queued']);
    }

    public function test_failed_delivery_retries_with_backoff_then_gives_up_without_leaking_token(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'secret detail'], 500)]);
        $this->configure();
        $manager = app(NotificationManager::class);
        $id = $manager->enqueue('test', null, 'info', 'Teste', 'x');

        for ($i = 1; $i <= 5; $i++) {
            $manager->deliver();
            $this->travel(20)->minutes();
        }
        $row = DB::table('notification_queue')->find($id);
        $this->assertSame('failed', $row->status);
        $this->assertSame(5, $row->attempts);
        $this->assertSame('TELEGRAM_HTTP_ERROR', $row->last_error);
    }

    public function test_html_in_titles_is_escaped(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure();
        $manager = app(NotificationManager::class);
        $manager->enqueue('alert', 'k', 'warning', '<script>x</script>', 'a & b');
        $manager->deliver();
        Http::assertSent(fn ($r) => str_contains($r['text'], '&lt;script&gt;') && str_contains($r['text'], 'a &amp; b'));
    }

    public function test_topic_id_is_sent_only_when_configured(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure(['chat_id' => '-1001234567890', 'thread_id' => 1411]);
        $manager = app(NotificationManager::class);
        $manager->enqueue('test', null, 'info', 'Teste', '');
        $manager->deliver();
        Http::assertSent(fn ($r) => $r['message_thread_id'] === 1411 && $r['chat_id'] === '-1001234567890');

        $this->configure(['thread_id' => null]);
        $manager->enqueue('test', null, 'info', 'Teste', '');
        $manager->deliver();
        Http::assertSent(fn ($r) => ! isset($r['message_thread_id']));
    }

    public function test_daily_summary_is_sent_once_per_period_after_its_time(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure(['daily_enabled' => true, 'daily_time' => '08:00']);
        $manager = app(NotificationManager::class);

        $this->travelTo(now('America/Sao_Paulo')->setTime(7, 0)->utc());
        $this->assertSame(0, $manager->summaries(), 'before the scheduled time');

        $this->travelTo(now('America/Sao_Paulo')->setTime(8, 5)->utc());
        $this->assertSame(1, $manager->summaries());
        $this->assertSame(0, $manager->summaries(), 'same period is never queued twice');
        $this->travel(2)->hours();
        $this->assertSame(0, $manager->summaries());

        $this->travel(1)->days();
        $this->assertSame(1, $manager->summaries(), 'next day, new period');
        $this->assertSame(2, DB::table('notification_queue')->where('kind', 'summary')->count());
    }

    public function test_weekly_summary_only_on_configured_weekday_and_counts_the_period(): void
    {
        $this->configure(['weekly_enabled' => true, 'weekly_day' => 2, 'weekly_time' => '08:00']); // quarta
        $manager = app(NotificationManager::class);

        $this->travelTo(Carbon::parse('2026-10-07 09:00', 'America/Sao_Paulo')->utc()); // quarta
        $this->assertSame(1, $manager->summaries());
        $this->travelTo(Carbon::parse('2026-10-08 09:00', 'America/Sao_Paulo')->utc()); // quinta
        $this->assertSame(0, $manager->summaries());
    }

    public function test_summary_body_counts_period_events(): void
    {
        $summary = app(NotificationSummary::class);
        $this->travelTo(Carbon::parse('2026-10-07 09:00', 'America/Sao_Paulo')->utc());
        [$title, $body, $key] = $summary->build('daily', app(InstanceTimezone::class)->localNow());
        $this->assertSame('Resumo diário', $title);
        $this->assertSame('summary:daily:2026-10-06', $key);
        $this->assertStringContainsString('Backups concluídos: 0', $body);
        $this->assertStringContainsString('Período: 06/10 00:00 a 07/10 00:00', $body);
    }

    public function test_summary_preview_is_queued_and_viewer_cannot(): void
    {
        $this->configure();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('settings.notifications.summary-test', 'weekly'))->assertRedirect();
        $this->assertDatabaseHas('notification_queue', ['kind' => 'test', 'severity' => 'summary']);
        $this->post('/settings/notifications/summary-test/monthly')->assertNotFound();

        $this->actingAs(User::factory()->viewer()->create());
        $this->post(route('settings.notifications.summary-test', 'daily'))->assertForbidden();
    }

    public function test_disabled_channel_still_delivers_test_message_only(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->configure(['enabled' => false]);
        $manager = app(NotificationManager::class);
        $manager->enqueue('alert', 'k', 'warning', 'Alerta', '');
        $manager->enqueue('test', null, 'info', 'Teste', '');
        $this->assertSame(1, $manager->deliver()['sent']);
    }
}
