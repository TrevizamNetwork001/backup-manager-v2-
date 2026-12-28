<?php

namespace Tests\Feature;

use App\Models\BackupArtifact;
use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Credential;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\FtpAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\DevicePurgeService;
use App\Services\EngineHealth;
use App\Services\EngineJobService;
use App\Services\FtpAccountDeletionService;
use App\Services\HuaweiFtpBackupPolicy;
use App\Services\MegaBridgeClient;
use App\Services\NotificationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class FtpDeletionTest extends TestCase
{
    use RefreshDatabase;

    private string $ftpRoot;

    private string $backupRoot;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        $base = sys_get_temp_dir().'/ftp-core2-test-'.bin2hex(random_bytes(8));
        $this->ftpRoot = $base.'/ftp';
        $this->backupRoot = $base.'/backups';
        mkdir($this->ftpRoot, 0700, true);
        mkdir($this->backupRoot, 0700, true);
        config(['backup.ftp_root' => $this->ftpRoot, 'backup.storage_root' => $this->backupRoot]);
        $this->adminUser = User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->adminUser);
    }

    protected function tearDown(): void
    {
        $this->erase(dirname($this->ftpRoot));
        parent::tearDown();
    }

    private function erase(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        if (! is_dir($path)) {
            return;
        }
        foreach (new \FilesystemIterator($path) as $item) {
            $this->erase($item->getPathname());
        }
        rmdir($path);
    }

    private function account(string $purpose = 'backup', string $layout = 'account', string $name = 'olt_test'): FtpAccount
    {
        $device = null;
        if ($purpose === 'backup') {
            $site = Site::firstOrCreate(['name' => 'Lab'], ['is_active' => true]);
            $device = Device::create(['site_id' => $site->id, 'name' => $name, 'management_ip' => '192.0.2.'.(10 + Device::count()),
                'vendor' => 'Huawei', 'platform' => 'olt', 'is_active' => true]);
        }
        $account = new FtpAccount(['device_id' => $device?->id, 'account_uuid' => (string) Str::uuid(),
            'purpose' => $purpose, 'home_layout' => $layout, 'username' => $name, 'is_active' => true]);
        $account->secret = 'SecurePassword123!';
        $account->save();
        mkdir($account->homePath(), 0700, true);
        $this->physicalReport($account);

        return $account;
    }

    private function physicalReport(FtpAccount $account, array $changes = []): void
    {
        $report = array_replace_recursive([
            'status' => 'ok', 'safe' => true, 'home_exists' => true,
            'incoming' => ['files' => 0, 'bytes' => 0], 'processing' => ['files' => 0, 'bytes' => 0],
            'quarantine' => ['files' => 0, 'bytes' => 0], 'blockers' => [],
        ], $changes);
        app(FtpAccountDeletionService::class)->physicalReport($account->id, $account->getRawOriginal('updated_at'),
            base64_encode(json_encode($report)));
    }

    private function privilegedResult(FtpAccount $account, int $files = 0, int $bytes = 0): string
    {
        return base64_encode(json_encode(['status' => 'ok', 'files_removed' => $files, 'bytes_removed' => $bytes]));
    }

    private function receipt(FtpAccount $account, string $token, string $status, ?string $relative = null, int $size = 4): void
    {
        DB::table('ftp_received_files')->insert(['ftp_account_id' => $account->id, 'claim_token' => $token,
            'original_filename' => 'test.cfg', 'size_bytes' => $size, 'sha256' => hash('sha256', 'data'),
            'status' => $status, 'relative_path' => $relative, 'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function execution(FtpAccount $account, string $content = 'data'): BackupExecution
    {
        $policy = BackupPolicy::create(['name' => 'FTP '.$account->id, 'method' => 'ftp_push', 'artifact_mode' => 'config',
            'schedule_type' => 'manual', 'is_active' => true]);
        $credential = new Credential(['device_id' => $account->device_id, 'name' => 'FTP', 'type' => 'ftp', 'username' => $account->username, 'is_active' => true]);
        $credential->secret = 'SecurePassword123!';
        $credential->save();
        $association = DeviceBackupPolicy::create(['device_id' => $account->device_id, 'backup_policy_id' => $policy->id,
            'credential_id' => $credential->id, 'is_active' => true]);
        $job = BackupExecution::create(['device_backup_policy_id' => $association->id, 'backup_policy_id' => $policy->id,
            'device_id' => $account->device_id, 'credential_id' => $credential->id, 'ftp_account_id' => $account->id,
            'origin' => 'ftp_received', 'status' => 'succeeded', 'attempt' => 1]);
        $relative = app(EngineJobService::class)->relativePath($job);
        $path = $this->backupRoot.'/'.$relative;
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        file_put_contents($path, $content);
        BackupArtifact::create(['backup_execution_id' => $job->id, 'device_id' => $job->device_id,
            'backup_policy_id' => $policy->id, 'type' => 'config', 'storage' => 'local', 'relative_path' => $relative,
            'original_filename' => 'test.cfg', 'size_bytes' => strlen($content), 'sha256' => hash('sha256', $content),
            'validated_at' => now()]);

        return $job;
    }

    public function test_device_purge_waits_for_ftp_revocation_then_removes_linked_history(): void
    {
        $account = $this->account();
        $deviceId = $account->device_id;
        $job = $this->execution($account);
        $artifact = BackupArtifact::where('backup_execution_id', $job->id)->firstOrFail();
        $path = $this->backupRoot.'/'.$artifact->relative_path;
        DB::table('mega_backup_settings')->where('id', 1)->update(['account_email' => 'teste@example.com']);
        $megaCopyId = DB::table('mega_backup_copies')->insertGetId([
            'kind' => 'device', 'account_email' => 'teste@example.com', 'device_id' => $deviceId,
            'file_name' => 'olt_test-backup.bmenc', 'remote_path' => '/BackupManager/olt_test/01-01-2026/olt_test-backup.bmenc',
            'status' => 'verified', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('audit_events')->insert(['action' => 'backup_execution.succeeded', 'resource_type' => 'backup_execution',
            'resource_id' => (string) $job->id, 'resource_label' => null, 'result' => 'success', 'metadata' => '{}', 'created_at' => now()]);
        $this->get(route('devices.purge.preview', $account->device))->assertOk()
            ->assertSee('Resumo do impacto')->assertSee('Conta FTP')->assertSee('Confirmar exclusão');

        $this->post(route('devices.purge', $account->device),
            ['confirmation' => 'EXCLUIR EQUIPAMENTO '.$account->device->name])
            ->assertRedirect(route('devices.index', ['purging' => $deviceId]));

        $this->assertDatabaseHas('devices', ['id' => $deviceId, 'is_active' => false]);
        $this->assertDatabaseHas('device_purge_requests', ['device_id' => $deviceId]);
        $this->assertSame('all', $account->fresh()->deletion_mode);
        $this->get(route('devices.purge.preview', $account->device))->assertOk()
            ->assertSee('Exclusão em andamento')->assertDontSee('Confirmar exclusão');
        $this->get(route('devices.index', ['purging' => $deviceId]))->assertOk()
            ->assertSee('Exclusão em andamento: olt_test')
            ->assertSee('Esta lista será atualizada automaticamente.')
            ->assertSee('setTimeout(() => location.reload(), 5000)', false)
            ->assertSee('Excluindo');

        app(FtpAccountDeletionService::class)->finalize($account->fresh(), $this->privilegedResult($account));

        $this->assertDatabaseMissing('devices', ['id' => $deviceId]);
        $this->assertDatabaseMissing('device_purge_requests', ['device_id' => $deviceId]);
        $this->assertDatabaseMissing('backup_executions', ['id' => $job->id]);
        $this->assertDatabaseMissing('credentials', ['device_id' => $deviceId]);
        $this->assertDatabaseMissing('audit_events', ['resource_type' => 'backup_execution', 'resource_id' => (string) $job->id]);
        $this->assertFalse(file_exists($path));
        $this->assertDatabaseCount('device_purge_files', 0);
        $this->assertDatabaseHas('backup_policies', ['id' => $job->backup_policy_id]);
        $this->assertDatabaseHas('mega_backup_copies', ['id' => $megaCopyId, 'status' => 'verified']);
        $this->get(route('devices.index', ['purging' => $deviceId]))->assertOk()
            ->assertSee('Exclusão concluída: olt_test foi removido da lista de equipamentos.')
            ->assertDontSee('Esta lista será atualizada automaticamente.');
    }

    public function test_device_purge_can_delete_verified_mega_copies_when_explicitly_selected(): void
    {
        $account = $this->account(name: 'olt_mega');
        $deviceId = $account->device_id;
        $remotePath = '/BackupManager/olt_mega/01-01-2026/olt_mega-backup.bmenc';
        DB::table('mega_backup_settings')->where('id', 1)->update(['account_email' => 'teste@example.com']);
        $copyId = DB::table('mega_backup_copies')->insertGetId([
            'kind' => 'device', 'account_email' => 'teste@example.com', 'device_id' => $deviceId,
            'file_name' => 'olt_mega-backup.bmenc', 'remote_path' => $remotePath,
            'status' => 'verified', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(NotificationSettings::class)->save(['enabled' => true, 'chat_id' => '-100123'],
            '123456789:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA');
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->once()->with(['action' => 'delete', 'remote_path' => $remotePath], 130)
            ->andReturn(['deleted' => true]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->get(route('devices.purge.preview', $account->device))->assertOk()
            ->assertSee('Apagar também do MEGA')->assertSee('1 cópia(s) verificada(s)');
        $this->post(route('devices.purge', $account->device), [
            'confirmation' => 'EXCLUIR EQUIPAMENTO olt_mega', 'delete_mega_copies' => '1',
        ])->assertRedirect(route('devices.index', ['purging' => $deviceId]));
        app(DevicePurgeService::class)->finish($deviceId);
        $this->assertDatabaseHas('mega_backup_copies', ['id' => $copyId, 'status' => 'verified']);
        app(FtpAccountDeletionService::class)->finalize($account->fresh(), $this->privilegedResult($account));

        $this->assertDatabaseMissing('devices', ['id' => $deviceId]);
        $this->assertDatabaseHas('mega_backup_copies', ['id' => $copyId, 'status' => 'deleted']);
        $this->assertDatabaseHas('notification_queue', [
            'condition_key' => 'device:purged:'.$deviceId,
            'title' => '🗑️ Equipamento excluído: olt_mega',
            'body' => 'Cadastro e arquivos locais removidos. As cópias da conta MEGA selecionada também foram apagadas.',
        ]);
    }

    public function test_device_purge_waits_if_selected_mega_account_is_not_connected(): void
    {
        $account = $this->account(name: 'olt_mega_retry');
        $deviceId = $account->device_id;
        DB::table('mega_backup_settings')->where('id', 1)->update(['account_email' => 'teste@example.com']);
        $copyId = DB::table('mega_backup_copies')->insertGetId([
            'kind' => 'device', 'account_email' => 'teste@example.com', 'device_id' => $deviceId,
            'file_name' => 'backup.bmenc', 'remote_path' => '/BackupManager/olt_mega_retry/01-01-2026/backup.bmenc',
            'status' => 'verified', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'other@example.com']);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->post(route('devices.purge', $account->device), [
            'confirmation' => 'EXCLUIR EQUIPAMENTO olt_mega_retry', 'delete_mega_copies' => '1',
        ])->assertRedirect(route('devices.index', ['purging' => $deviceId]));
        app(FtpAccountDeletionService::class)->finalize($account->fresh(), $this->privilegedResult($account));

        $this->assertDatabaseHas('devices', ['id' => $deviceId, 'is_active' => false]);
        $this->assertDatabaseHas('device_purge_requests', ['device_id' => $deviceId, 'delete_mega_copies' => true]);
        $this->assertDatabaseHas('mega_backup_copies', ['id' => $copyId, 'status' => 'verified']);
    }

    public function test_device_purge_waits_for_ftp_inspection_before_enabling_confirmation(): void
    {
        $account = $this->account();
        DB::table('audit_events')->where('action', 'ftp.physical.inspect')
            ->where('resource_id', (string) $account->id)->delete();

        $waiting = $this->get(route('devices.purge.preview', $account->device))->assertOk()
            ->assertSee('Verificando a conta FTP')
            ->assertSee('Você já pode digitar a frase de confirmação.')
            ->assertSee('Esta página será atualizada automaticamente.')
            ->assertSee('Aguardando verificação FTP')
            ->assertSee('sessionStorage.getItem(key)', false)
            ->assertSee('setTimeout(() => location.reload(), 5000)', false);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="confirmation"[^>]*\bdisabled\b/', $waiting->getContent());
        $this->assertMatchesRegularExpression('/<button[^>]*type="submit"[^>]*\bdisabled\b/', $waiting->getContent());

        $this->physicalReport($account);
        $ready = $this->get(route('devices.purge.preview', $account->device))->assertOk()
            ->assertDontSee('Esta página será atualizada automaticamente.')
            ->assertSee('a remoção começa sem outra confirmação')
            ->assertSee('Excluir equipamento');
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*id="confirmation"[^>]*\bdisabled\b/', $ready->getContent());
        $this->assertDoesNotMatchRegularExpression('/<button[^>]*type="submit"[^>]*\bdisabled\b/', $ready->getContent());
    }

    public function test_storage_health_reports_total_bytes_of_available_backups(): void
    {
        $first = $this->account(name: 'olt_first');
        $second = $this->account(name: 'olt_second');
        $firstJob = $this->execution($first, 'four');
        $this->execution($second, '123456');

        $storage = collect(app(EngineHealth::class)->report()['checks'])->firstWhere('check', 'storage')['metadata'];
        $this->assertSame(10, $storage['backup_bytes']);
        $this->assertSame(2, $storage['backup_count']);

        BackupArtifact::where('backup_execution_id', $firstJob->id)->update(['status' => 'deleted']);
        $storage = collect(app(EngineHealth::class)->report()['checks'])->firstWhere('check', 'storage')['metadata'];
        $this->assertSame(6, $storage['backup_bytes']);
        $this->assertSame(1, $storage['backup_count']);
    }

    public function test_device_purge_without_ftp_removes_verified_backup_file(): void
    {
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'MK-OLD', 'management_ip' => '192.0.2.10',
            'vendor' => 'MikroTik', 'platform' => 'network', 'is_active' => true]);
        $policy = BackupPolicy::create(['name' => 'SSH', 'method' => 'ssh_pull', 'artifact_mode' => 'config',
            'schedule_type' => 'manual', 'is_active' => true]);
        $association = DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $policy->id, 'is_active' => true]);
        $job = BackupExecution::create(['device_backup_policy_id' => $association->id, 'backup_policy_id' => $policy->id,
            'device_id' => $device->id, 'origin' => 'manual', 'status' => 'succeeded']);
        $relative = app(EngineJobService::class)->relativePath($job);
        $path = $this->backupRoot.'/'.$relative;
        mkdir(dirname($path), 0700, true);
        file_put_contents($path, 'backup');
        BackupArtifact::create(['backup_execution_id' => $job->id, 'device_id' => $device->id,
            'backup_policy_id' => $policy->id, 'type' => 'config', 'storage' => 'local', 'relative_path' => $relative,
            'original_filename' => 'old.rsc', 'size_bytes' => 6, 'sha256' => hash('sha256', 'backup'),
            'validated_at' => now()]);

        app(DevicePurgeService::class)->request($device, 'EXCLUIR EQUIPAMENTO MK-OLD', $this->adminUser->id, null);

        $this->assertDatabaseMissing('devices', ['id' => $device->id]);
        $this->assertFalse(file_exists($path));
        $this->assertDatabaseCount('device_purge_files', 0);
        $this->assertDatabaseHas('backup_policies', ['id' => $policy->id]);
    }

    private function requestAndFinalize(FtpAccount $account, string $mode): void
    {
        $phrase = ['account' => 'EXCLUIR ', 'ftp_data' => 'EXCLUIR DADOS ', 'all' => 'APAGAR TUDO '][$mode].$account->username;
        $this->delete(route('ftp.delete', $account), ['mode' => $mode, 'confirmation' => $phrase])
            ->assertRedirect(route('ftp.index'));
        $this->assertFalse($account->fresh()->is_active);
        Artisan::call('ftp:accounts');
        $rows = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse(collect($rows)->firstWhere('id', $account->id)['is_active']);
        if ($mode !== 'account') {
            foreach (new \FilesystemIterator($account->homePath()) as $item) {
                unlink($item->getPathname());
            }
            foreach (['quarantine', 'processing'] as $area) {
                $directory = $this->ftpRoot.'/'.$area;
                if (is_dir($directory)) {
                    foreach (new \FilesystemIterator($directory) as $item) {
                        unlink($item->getPathname());
                    }
                }
            }
        }
        app(FtpAccountDeletionService::class)->finalize($account->fresh(), $this->privilegedResult($account));
    }

    public function test_delete_returns_to_ftp_list_while_revocation_runs_in_background(): void
    {
        $account = $this->account('backup', 'account', 'olt_typo');

        $this->followingRedirects()->delete(route('ftp.delete', $account), [
            'mode' => 'account', 'confirmation' => 'EXCLUIR olt_typo',
        ])->assertOk()->assertSee('Exclusão solicitada.')
            ->assertSee('class="alert alert--info" role="status"', false)
            ->assertDontSee('toast-notice', false)
            ->assertDontSee('data-toast="true"', false)
            ->assertSee('Exclusão em andamento');
        $this->assertSame('account', $account->fresh()->deletion_mode);
    }

    public function test_preview_and_account_only_preserve_backups_and_release_device(): void
    {
        foreach (['legacy', 'account'] as $layout) {
            $account = $this->account('backup', $layout, 'olt_'.$layout);
            $job = $this->execution($account);
            $this->receipt($account, str_repeat($layout === 'legacy' ? 'a' : 'b', 32), 'stored', $job->artifact->relative_path);
            $preview = app(FtpAccountDeletionService::class)->preview($account);
            $this->assertSame(1, $preview['receipts']);
            $this->assertSame(4, $preview['artifact_bytes']);
            $this->assertTrue($preview['device_released']);
            $this->requestAndFinalize($account, 'account');
            $this->assertDatabaseMissing('ftp_accounts', ['id' => $account->id]);
            $this->assertDatabaseHas('backup_executions', ['id' => $job->id, 'ftp_account_id' => null]);
            $this->assertDatabaseHas('ftp_received_files', ['claim_token' => str_repeat($layout === 'legacy' ? 'a' : 'b', 32), 'ftp_account_id' => null]);
            $this->assertFileExists($this->backupRoot.'/'.$job->artifact->relative_path);
            $this->assertFalse($account->device->ftpAccount()->exists());
            $this->get(route('ftp.index'))->assertOk()->assertSee($account->device->name);
            $job->association->update(['is_active' => false]);
            $this->post(route('ftp.store'), ['purpose' => 'backup', 'device_id' => $account->device_id,
                'username' => 'replacement_'.$layout, 'password' => 'AnotherSecurePassword123!',
                'password_confirmation' => 'AnotherSecurePassword123!'])->assertOk();
            $this->assertSame('replacement_'.$layout, $account->device->fresh()->ftpAccount->username);
            if ($layout === 'legacy') {
                $this->assertDatabaseHas('device_backup_policies', ['id' => $job->device_backup_policy_id,
                    'is_active' => true, 'credential_id' => null, 'archived_at' => null]);
            }
        }
    }

    public function test_delete_and_recreate_huawei_account_preserves_operational_policy(): void
    {
        $account = $this->account();
        $policy = app(HuaweiFtpBackupPolicy::class)->ensure($account->device);
        $this->requestAndFinalize($account, 'account');
        $this->assertDatabaseHas('device_backup_policies', ['id' => $policy->id, 'is_active' => true]);
        $this->post(route('ftp.store'), ['device_id' => $account->device_id, 'username' => 'recreated_olt',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $fresh = FtpAccount::where('username', 'recreated_olt')->firstOrFail();
        $this->assertNotSame($account->account_uuid, $fresh->account_uuid);
        $this->assertDatabaseCount('device_backup_policies', 1);
        DB::table('ftp_accounts')->where('id', $fresh->id)->update(['provisioned_at' => now(), 'sync_error' => null]);
        $result = app(EngineJobService::class)->receiveFtp($fresh->device_id, bin2hex(random_bytes(16)),
            'olt.cfg', time(), bin2hex(random_bytes(16)));
        $this->assertSame('running', $result['status']);
        $this->assertSame($fresh->id, $result['ftp_account_id']);
    }

    public function test_ftp_data_removes_transient_files_but_preserves_artifact(): void
    {
        $account = $this->account();
        $job = $this->execution($account);
        file_put_contents($account->homePath().'/upload.cfg', 'incoming');
        touch($account->homePath().'/upload.cfg', time() - 120);
        $token = str_repeat('c', 32);
        $this->receipt($account, $token, 'quarantined');
        mkdir($this->ftpRoot.'/quarantine');
        file_put_contents($this->ftpRoot.'/quarantine/'.$token.'.quarantine', 'bad');
        file_put_contents($this->ftpRoot.'/quarantine/'.$token.'.json', json_encode(['ftp_account_id' => $account->id]));
        $this->physicalReport($account, ['incoming' => ['files' => 1], 'quarantine' => ['files' => 2]]);
        $this->requestAndFinalize($account, 'ftp_data');
        $this->assertFileDoesNotExist($account->homePath().'/upload.cfg');
        $this->assertFileDoesNotExist($this->ftpRoot.'/quarantine/'.$token.'.quarantine');
        $this->assertDatabaseMissing('ftp_received_files', ['claim_token' => $token]);
        $this->assertDatabaseHas('backup_artifacts', ['backup_execution_id' => $job->id]);
    }

    public function test_all_removes_only_linked_artifact_and_execution(): void
    {
        $account = $this->account();
        $other = $this->account('backup', 'account', 'other_olt');
        $job = $this->execution($account, 'first');
        $otherJob = $this->execution($other, 'other');
        $path = $this->backupRoot.'/'.$job->artifact->relative_path;
        $otherPath = $this->backupRoot.'/'.$otherJob->artifact->relative_path;
        DB::table('telegram_backup_sends')->insert([
            ['backup_artifact_id' => $job->artifact->id, 'status' => 'failed', 'created_at' => now(), 'updated_at' => now()],
            ['backup_artifact_id' => $otherJob->artifact->id, 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->requestAndFinalize($account, 'all');
        $this->assertFileDoesNotExist($path);
        $this->assertFileExists($otherPath);
        $this->assertDatabaseMissing('backup_executions', ['id' => $job->id]);
        $this->assertDatabaseHas('backup_executions', ['id' => $otherJob->id]);
        $this->assertDatabaseMissing('telegram_backup_sends', ['backup_artifact_id' => $job->artifact->id]);
        $this->assertDatabaseHas('telegram_backup_sends', ['backup_artifact_id' => $otherJob->artifact->id]);
        $this->assertDatabaseHas('devices', ['id' => $account->device_id]);
    }

    public function test_file_server_modes_and_path_safety(): void
    {
        $account = $this->account('file_server', 'account', 'files_one');
        $token = str_repeat('d', 32);
        $relative = 'ftp-files/'.$account->account_uuid.'/'.$token;
        mkdir(dirname($this->backupRoot.'/'.$relative), 0700, true);
        file_put_contents($this->backupRoot.'/'.$relative, 'data');
        $this->receipt($account, $token, 'stored', $relative);
        $preview = app(FtpAccountDeletionService::class)->preview($account);
        $this->assertSame(1, $preview['stored_files']);
        $this->assertSame(4, $preview['stored_bytes']);
        $this->assertSame(0, $preview['executions']);
        $this->requestAndFinalize($account, 'ftp_data');
        $this->assertFileDoesNotExist($this->backupRoot.'/'.$relative);
        $this->assertDatabaseCount('backup_executions', 0);
    }

    public function test_file_server_account_only_preserves_stored_file_and_history(): void
    {
        $account = $this->account('file_server', 'account', 'files_keep');
        $token = str_repeat('1', 32);
        $relative = 'ftp-files/'.$account->account_uuid.'/'.$token;
        mkdir(dirname($this->backupRoot.'/'.$relative), 0700, true);
        file_put_contents($this->backupRoot.'/'.$relative, 'data');
        $this->receipt($account, $token, 'stored', $relative);
        $this->requestAndFinalize($account, 'account');
        $this->assertFileExists($this->backupRoot.'/'.$relative);
        $this->assertDatabaseHas('ftp_received_files', ['claim_token' => $token, 'ftp_account_id' => null]);
    }

    public function test_invalid_confirmation_active_claim_symlink_and_authorization(): void
    {
        $account = $this->account();
        $this->delete(route('ftp.delete', $account), ['mode' => 'all', 'confirmation' => 'EXCLUIR '.$account->username])
            ->assertSessionHasErrors('confirmation');
        $this->assertTrue($account->fresh()->is_active);
        $token = str_repeat('e', 32);
        $this->receipt($account, $token, 'processing');
        $this->delete(route('ftp.delete', $account), ['mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS '.$account->username])
            ->assertSessionHasErrors('mode');
        DB::table('ftp_received_files')->where('claim_token', $token)->delete();
        symlink('/etc/hosts', $account->homePath().'/link');
        $this->physicalReport($account, ['status' => 'error', 'safe' => false, 'blockers' => ['symlink_detected']]);
        $this->delete(route('ftp.delete', $account), ['mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS '.$account->username])
            ->assertSessionHasErrors('mode');
        unlink($account->homePath().'/link');
        $this->physicalReport($account);
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->delete(route('ftp.delete', $account), ['mode' => 'account', 'confirmation' => 'EXCLUIR '.$account->username])->assertForbidden();
    }

    public function test_account_deletion_is_blocked_while_execution_waits_for_retry(): void
    {
        $account = $this->account();
        $job = $this->execution($account);
        $job->update(['status' => 'retry_wait', 'next_attempt_at' => now()->addMinute()]);

        $this->delete(route('ftp.delete', $account), [
            'mode' => 'account', 'confirmation' => 'EXCLUIR '.$account->username,
        ])->assertSessionHasErrors('mode');

        $this->assertTrue($account->fresh()->is_active);
        $this->assertSame('retry_wait', $job->fresh()->status);
    }

    public function test_each_mode_accepts_only_its_exact_confirmation(): void
    {
        $prefixes = ['account' => 'EXCLUIR ', 'ftp_data' => 'EXCLUIR DADOS ', 'all' => 'APAGAR TUDO '];
        $number = 0;

        foreach ($prefixes as $mode => $prefix) {
            foreach ($prefixes as $otherMode => $otherPrefix) {
                if ($otherMode === $mode) {
                    continue;
                }
                $account = $this->account('backup', 'account', 'olt_contract_'.(++$number));
                $this->delete(route('ftp.delete', $account), ['mode' => $mode, 'confirmation' => $otherPrefix.$account->username])
                    ->assertSessionHasErrors(['confirmation' => 'A frase de confirmação não corresponde ao modo selecionado.']);
                $this->assertTrue($account->fresh()->is_active);
                $this->assertNull($account->fresh()->deletion_mode);
            }

            $account = $this->account('backup', 'account', 'olt_contract_'.(++$number));
            $this->delete(route('ftp.delete', $account), ['mode' => $mode, 'confirmation' => $prefix.$account->username])
                ->assertSessionHasNoErrors();
            $this->assertSame($mode, $account->fresh()->deletion_mode);
        }
    }

    public function test_missing_invalid_and_inexact_inputs_show_validation_errors(): void
    {
        $account = $this->account();
        $url = route('ftp.delete', $account);
        $valid = ['mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS olt_test'];

        $this->delete($url, ['confirmation' => $valid['confirmation']])
            ->assertSessionHasErrors(['mode' => 'Selecione um modo de exclusão.']);
        $this->delete($url, ['mode' => 'unknown', 'confirmation' => $valid['confirmation']])
            ->assertSessionHasErrors(['mode' => 'Selecione um modo de exclusão válido.']);
        $this->delete($url, ['mode' => 'ftp_data'])
            ->assertSessionHasErrors(['confirmation' => 'Informe a frase de confirmação.']);
        foreach (['excluir DADOS olt_test', 'EXCLUIR DADOS olt_test ', ' EXCLUIR DADOS olt_test'] as $phrase) {
            $this->delete($url, ['mode' => 'ftp_data', 'confirmation' => $phrase])
                ->assertSessionHasErrors('confirmation');
        }
        $this->assertTrue($account->fresh()->is_active);
        $this->assertNull($account->fresh()->deletion_mode);
    }

    public function test_delete_form_requires_explicit_mode_selection(): void
    {
        $account = $this->account();

        $response = $this->get(route('ftp.show', ['ftpAccount' => $account, 'deletion_preview' => 1]));

        $response->assertOk()
            ->assertSee('class="device-purge-hero"', false)
            ->assertSee('class="device-purge-stats"', false)
            ->assertSee('class="ftp-purge-options"', false)
            ->assertDontSee('Ver detalhes técnicos e caminhos')
            ->assertDontSee('id="ftp-delete-dialog"', false)
            ->assertSee('id="ftp-delete-phrase" aria-live="polite">Escolha uma opção acima', false)
            ->assertSee('id="ftp-delete-submit"', false)
            ->assertSee('>Escolha o que excluir</button>', false)
            ->assertSee('value="account" required', false)
            ->assertDontSee('value="account" required checked', false)
            ->assertDontSee('value="ftp_data" checked', false)
            ->assertDontSee('value="all" checked', false)
            ->assertSee("all: 'Apagar tudo da conta'", false);
    }

    public function test_delete_error_returns_to_preview_with_selected_mode_and_correct_phrase(): void
    {
        $account = $this->account();
        $show = route('ftp.show', $account);
        $response = $this->followingRedirects()->from($show)->delete(route('ftp.delete', $account), [
            'mode' => 'ftp_data', 'confirmation' => 'EXCLUIR olt_test',
        ]);

        $response->assertOk()
            ->assertSee('A frase de confirmação não corresponde ao modo selecionado.')
            ->assertSee('id="ftp-delete-error"', false)
            ->assertSee('value="ftp_data" checked', false)
            ->assertSee('id="ftp-delete-phrase" aria-live="polite">EXCLUIR DADOS olt_test', false)
            ->assertSee('const phrases =', false)
            ->assertSee('"ftp_data":"EXCLUIR DADOS olt_test"', false)
            ->assertSee('input[name="mode"]:checked', false)
            ->assertSee('confirmation.value =', false)
            ->assertDontSee('name="confirmation" value="EXCLUIR olt_test"', false);
        $response->assertSee('syncMode();', false);
    }

    public function test_failure_is_audited_and_retry_can_finish_after_path_is_fixed(): void
    {
        $account = $this->account('file_server', 'account', 'files_retry');
        $token = str_repeat('f', 32);
        $relative = 'ftp-files/'.$account->account_uuid.'/'.$token;
        mkdir(dirname($this->backupRoot.'/'.$relative), 0700, true);
        file_put_contents($this->backupRoot.'/'.$relative, 'data');
        $this->receipt($account, $token, 'stored', $relative);
        $this->delete(route('ftp.delete', $account), ['mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS files_retry'])->assertRedirect();
        unlink($this->backupRoot.'/'.$relative);
        symlink('/etc/hosts', $this->backupRoot.'/'.$relative);
        try {
            app(FtpAccountDeletionService::class)->finalize($account->fresh(), $this->privilegedResult($account));
            $this->fail('Symlink accepted');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('Symlink', $error->getMessage());
        }
        $this->assertDatabaseHas('ftp_accounts', ['id' => $account->id, 'is_active' => false]);
        $this->assertDatabaseHas('audit_events', ['resource_id' => (string) $account->id, 'result' => 'failed']);
        unlink($this->backupRoot.'/'.$relative);
        file_put_contents($this->backupRoot.'/'.$relative, 'data');
        app(FtpAccountDeletionService::class)->finalize($account->fresh(), $this->privilegedResult($account));
        $events = DB::table('audit_events')->where('resource_id', (string) $account->id)->where('action', 'ftp.account.delete_with_data')->orderBy('id')->get();
        $this->assertSame(['pending', 'failed', 'success'], $events->pluck('result')->all());
        $metadata = json_decode($events->last()->metadata, true);
        $this->assertSame(4, $metadata['bytes_removed']);
        $this->assertSame($this->adminUser->id, $events->last()->actor_user_id);
        $this->assertNotNull($events->last()->ip_address);
        $this->assertStringNotContainsString('SecurePassword123!', json_encode($events));
    }

    public function test_file_server_traversal_and_unattributed_artifact_block_destructive_modes(): void
    {
        $files = $this->account('file_server', 'account', 'files_unsafe');
        $token = str_repeat('2', 32);
        $this->receipt($files, $token, 'stored', '../outside');
        $this->assertSame('Há arquivos file_server sem vínculo seguro.', app(FtpAccountDeletionService::class)->preview($files)['safety_error']);
        $this->delete(route('ftp.delete', $files), ['mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS files_unsafe'])
            ->assertSessionHasErrors('mode');
        $this->assertTrue($files->fresh()->is_active);

        $backup = $this->account('backup', 'account', 'bad_artifact');
        $job = $this->execution($backup);
        DB::table('backup_artifacts')->where('backup_execution_id', $job->id)->update(['relative_path' => '../outside']);
        $this->assertSame(1, app(FtpAccountDeletionService::class)->preview($backup)['unattributable_artifacts']);
        $this->delete(route('ftp.delete', $backup), ['mode' => 'all', 'confirmation' => 'APAGAR TUDO bad_artifact'])
            ->assertSessionHasErrors('mode');
        $this->assertTrue($backup->fresh()->is_active);
    }

    public function test_delete_requires_csrf_token_outside_test_environment(): void
    {
        $account = $this->account();
        app()->detectEnvironment(fn () => 'production');
        try {
            $this->delete(route('ftp.delete', $account), ['mode' => 'account', 'confirmation' => 'EXCLUIR '.$account->username])
                ->assertStatus(419);
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
        $this->assertTrue($account->fresh()->is_active);
    }

    public function test_recent_incoming_upload_blocks_deletion(): void
    {
        $account = $this->account();
        file_put_contents($account->homePath().'/upload.cfg', 'partial');
        $this->physicalReport($account, ['safe' => false, 'incoming' => ['files' => 1], 'blockers' => ['recent_upload']]);
        $this->delete(route('ftp.delete', $account), ['mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS '.$account->username])
            ->assertSessionHasErrors('mode');
        $this->assertTrue($account->fresh()->is_active);
    }

    public function test_legacy_0700_preview_uses_privileged_report_and_unavailable_blocks(): void
    {
        $account = $this->account('backup', 'legacy', 'olt_teste');
        chmod($account->homePath(), 0700);
        $this->physicalReport($account, ['incoming' => ['files' => 2, 'bytes' => 4096]]);
        $preview = app(FtpAccountDeletionService::class)->preview($account);
        $this->assertSame(2, $preview['incoming']);
        $this->assertNull($preview['blocker']);
        $source = file_get_contents(app_path('Services/FtpAccountDeletionService.php'));
        $this->assertStringNotContainsString('directoryFiles($account->homePath())', $source);
        DB::table('audit_events')->where('action', 'ftp.physical.inspect')->delete();
        $preview = app(FtpAccountDeletionService::class)->preview($account);
        $this->assertSame('Estado físico FTP indisponível; exclusão bloqueada até nova verificação.', $preview['blocker']);
        $this->delete(route('ftp.delete', $account), ['mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS olt_teste'])
            ->assertSessionHasErrors('mode');
        $this->assertTrue($account->fresh()->is_active);
    }

    public function test_physical_warning_is_visible_only_for_current_deletion_intent(): void
    {
        $account = $this->account();
        DB::table('audit_events')->where('action', 'ftp.physical.inspect')->delete();
        $warning = 'Estado físico FTP indisponível; exclusão bloqueada até nova verificação.';

        $this->get(route('ftp.show', $account))->assertOk()->assertDontSee($warning);
        $this->assertDatabaseMissing('audit_events', ['action' => 'ftp.physical.request', 'resource_id' => (string) $account->id]);

        $this->get(route('ftp.show', ['ftpAccount' => $account, 'deletion_preview' => 1]))
            ->assertOk()->assertSee($warning);
        $this->assertDatabaseHas('audit_events', ['action' => 'ftp.physical.request', 'resource_id' => (string) $account->id]);

        $account->deletion_mode = 'ftp_data';
        $account->is_active = false;
        $account->save();
        $this->get(route('ftp.show', $account))->assertOk()->assertSee($warning);

        app(FtpAccountDeletionService::class)->physicalFailed($account->id, 'filesystem_permission_denied');
        $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('Permissão insuficiente no ftp-admin')
            ->assertSee($warning);
    }

    public function test_physical_inspection_remains_usable_while_operator_confirms_deletion(): void
    {
        $account = $this->account('file_server', 'account', 'files_expiry');
        DB::table('audit_events')->where('action', 'ftp.physical.inspect')
            ->where('resource_id', (string) $account->id)
            ->update(['created_at' => now()->subSeconds(90)]);

        $this->assertNull(app(FtpAccountDeletionService::class)->preview($account)['blocker']);

        DB::table('audit_events')->where('action', 'ftp.physical.inspect')
            ->where('resource_id', (string) $account->id)
            ->update(['created_at' => now()->subSeconds(301)]);

        $this->assertSame('Estado físico FTP indisponível; exclusão bloqueada até nova verificação.',
            app(FtpAccountDeletionService::class)->preview($account)['blocker']);
    }

    public function test_finalization_requires_privileged_success_result(): void
    {
        $account = $this->account();
        $this->delete(route('ftp.delete', $account), ['mode' => 'account', 'confirmation' => 'EXCLUIR olt_test'])
            ->assertSessionHasNoErrors();
        try {
            app(FtpAccountDeletionService::class)->finalize($account->fresh(), base64_encode(json_encode(['status' => 'error'])));
            $this->fail('Resultado inválido aceito.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Resultado físico FTP inválido.', $error->getMessage());
        }
        $this->assertDatabaseHas('ftp_accounts', ['id' => $account->id, 'device_id' => $account->device_id]);
    }

    public function test_request_path_is_ignored_and_physical_retry_keeps_account_inactive(): void
    {
        $account = $this->account('backup', 'legacy', 'olt_path');
        $this->delete(route('ftp.delete', $account), [
            'mode' => 'ftp_data', 'confirmation' => 'EXCLUIR DADOS olt_path',
            'path' => '/data/ftp', 'root' => '/data/ftp/accounts',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($account->fresh()->is_active);
        app(FtpAccountDeletionService::class)->puredbRevoked($account->id);
        app(FtpAccountDeletionService::class)->physicalFailed($account->id, 'filesystem_permission_denied');
        $this->assertDatabaseHas('ftp_accounts', ['id' => $account->id, 'is_active' => false,
            'deletion_mode' => 'ftp_data']);
        $events = DB::table('audit_events')->where('resource_id', (string) $account->id)
            ->where('action', 'ftp.account.delete_with_data')->orderBy('id')->pluck('result')->all();
        $this->assertSame(['pending', 'puredb_revoked', 'failed'], $events);
        $this->assertStringContainsString('Permissão insuficiente', $account->fresh()->deletion_error);
    }
}
