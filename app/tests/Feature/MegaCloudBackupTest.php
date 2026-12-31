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
use App\Services\EngineJobService;
use App\Services\MegaBridgeClient;
use App\Services\MegaCloudBackup;
use App\Services\MegaSystemFingerprint;
use App\Services\SystemBackupArchive;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MegaCloudBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('m', 32))]);
        $this->withServerVariables(['HTTPS' => 'on']);
        URL::forceScheme('https');
        $this->root = sys_get_temp_dir().'/mega-test-'.bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        mkdir($this->root.'/stage', 0700);
        mkdir($this->root.'/backups', 0700);
        config(['backup.mega_stage' => $this->root.'/stage', 'backup.storage_root' => $this->root.'/backups']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        if (isset($this->root) && is_dir($this->root)) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                $file->isDir() && ! $file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->root);
        }
        parent::tearDown();
    }

    public function test_new_installation_is_disabled_and_admin_sees_web_configuration(): void
    {
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => null]);
        $this->app->instance(MegaBridgeClient::class, $bridge);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('settings.edit'))->assertOk()->assertSee('Backup na nuvem · MEGA')
            ->assertSee('Conectar MEGA')->assertSee('Progresso do envio')
            ->assertSee('Horário da cópia dos dados do painel');
        $this->assertFalse((bool) DB::table('mega_backup_settings')->where('id', 1)->value('enabled'));
        $this->assertFalse((bool) DB::table('mega_backup_settings')->where('id', 1)->value('retention_enabled'));
    }

    public function test_manual_system_copy_has_context_without_recent_results_table(): void
    {
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_system' => true, 'copy_devices' => true,
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $this->app->instance(MegaBridgeClient::class, $bridge);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('settings.edit'))->assertOk()
            ->assertSee('Cópia manual dos dados do sistema')
            ->assertSee('Solicitar cópia agora')
            ->assertDontSee('Últimos resultados');
    }

    public function test_failed_copies_can_be_requeued_without_a_results_table(): void
    {
        DB::table('mega_backup_settings')->where('id', 1)->update(['account_email' => 'teste@example.com']);
        $copy = DB::table('mega_backup_copies')->insertGetId([
            'kind' => 'device', 'account_email' => 'teste@example.com',
            'file_name' => 'device-test.gz.bmenc', 'status' => 'failed',
            'attempts' => 5, 'error_code' => 'mega_unavailable',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('mega_backup_copies')->insert([
            'kind' => 'device', 'account_email' => 'other@example.com',
            'file_name' => 'other.gz.bmenc', 'status' => 'failed',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $this->app->instance(MegaBridgeClient::class, $bridge);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('settings.edit'))->assertOk()
            ->assertSee('Tentar novamente')->assertDontSee('Últimos resultados');
        $this->post(route('settings.mega-backup.retry-failed'))->assertRedirect();
        $this->assertDatabaseHas('mega_backup_copies', [
            'id' => $copy, 'status' => 'pending', 'attempts' => 0, 'error_code' => null,
        ]);
        $this->assertStringEndsWith('.gz.bmenc', DB::table('mega_backup_copies')->where('id', $copy)->value('file_name'));
        $this->assertDatabaseHas('mega_backup_copies', ['account_email' => 'other@example.com', 'status' => 'failed']);
    }

    public function test_admin_connects_without_persisting_password_or_mfa(): void
    {
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with([
            'action' => 'connect', 'email' => 'teste@example.com', 'password' => 'senha-sintetica', 'mfa' => '123456',
        ], 130)->andReturn(['email' => 'teste@example.com']);
        $this->app->instance(MegaBridgeClient::class, $bridge);
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('settings.mega-backup.connect'), [
            'email' => 'teste@example.com', 'password' => 'senha-sintetica', 'mfa' => '123456',
        ])->assertRedirect();
        $row = DB::table('mega_backup_settings')->where('id', 1)->first();
        $this->assertSame('teste@example.com', $row->account_email);
        $this->assertFalse((bool) $row->enabled);
        $this->assertStringNotContainsString('senha-sintetica', json_encode($row));
        $this->assertStringNotContainsString('123456', json_encode($row));
    }

    public function test_mega_space_is_presented_in_portuguese(): void
    {
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'usage'], 40)->andReturn([
            'raw' => "Cloud drive: 3388724 in 7 file(s)\nUSED STORAGE: 3388724 0.02% of 21474836480\n",
        ]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertSame('Espaço usado: 3,2 MB de 20,0 GB.', app(MegaCloudBackup::class)->usage());
    }

    public function test_admin_can_enable_remote_retention_separately_from_upload(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->put(route('settings.mega-backup.update'), [
            'folder' => 'BackupManager', 'scheduled_time' => '06:00',
            'retention_days' => 30, 'retention_count' => 10,
            'retention_enabled' => '1', 'enabled' => '0',
        ])->assertRedirect();

        $this->assertDatabaseHas('mega_backup_settings', [
            'id' => 1, 'enabled' => false, 'retention_enabled' => true, 'scheduled_time' => '06:00',
        ]);
    }

    public function test_progress_endpoint_reports_device_percentage_and_free_space_without_secrets(): void
    {
        DB::table('mega_backup_settings')->where('id', 1)->update(['account_email' => 'teste@example.com']);
        foreach ([['device', 'verified'], ['device', 'pending'], ['system', 'verified']] as $number => [$kind, $status]) {
            DB::table('mega_backup_copies')->insert([
                'kind' => $kind, 'account_email' => 'teste@example.com', 'file_name' => 'copy-'.$number.'.bmenc',
                'status' => $status, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'usage'], 40)->andReturn([
            'raw' => 'USED STORAGE: 1048576 5.00% of 20971520',
        ]);
        $this->app->instance(MegaBridgeClient::class, $bridge);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson(route('settings.mega-backup.progress'))->assertOk()
            ->assertJsonPath('progress.device_total', 2)
            ->assertJsonPath('progress.device_verified', 1)
            ->assertJsonPath('progress.percent', 50)
            ->assertJsonPath('progress.system_verified', 1)
            ->assertJsonPath('quota.used_bytes', 1048576)
            ->assertJsonPath('quota.free_bytes', 19922944)
            ->assertDontSee('teste@example.com');
    }

    public function test_progress_returns_to_zero_when_all_device_copies_are_verified(): void
    {
        DB::table('mega_backup_settings')->where('id', 1)->update(['account_email' => 'teste@example.com']);
        DB::table('mega_backup_copies')->insert([
            'kind' => 'device', 'account_email' => 'teste@example.com', 'file_name' => 'copy.gz.bmenc',
            'status' => 'verified', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(0.0, app(MegaCloudBackup::class)->progress()['percent']);
        $this->assertSame(1, app(MegaCloudBackup::class)->progress()['device_verified']);
    }

    public function test_other_roles_and_http_cannot_connect(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->post(route('settings.mega-backup.connect'), ['email' => 'teste@example.com', 'password' => 'x'])
            ->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->withServerVariables(['HTTPS' => 'off', 'SERVER_PORT' => 80, 'HTTP_X_FORWARDED_PROTO' => 'http']);
        $this->post(route('settings.mega-backup.connect'), ['email' => 'teste@example.com', 'password' => 'x'])
            ->assertForbidden();
    }

    public function test_validation_does_not_flash_mega_password_or_verification_code(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('settings.mega-backup.connect'), [
            'email' => 'invalid', 'password' => 'secret-example', 'mfa' => '123456',
        ])->assertSessionHasErrors('email');

        $this->assertArrayNotHasKey('password', session()->getOldInput());
        $this->assertArrayNotHasKey('mfa', session()->getOldInput());
    }

    public function test_disabled_worker_never_accesses_mega_or_queues_copies(): void
    {
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldNotReceive('call');
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertNull(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame(0, DB::table('mega_backup_copies')->count());
    }

    public function test_manual_system_copy_requires_system_option(): void
    {
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true, 'copy_system' => false,
        ]);
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('settings.mega-backup.run'))->assertSessionHasErrors('mega');
        $this->assertNull(DB::table('mega_backup_settings')->where('id', 1)->value('run_requested_at'));
    }

    public function test_system_copy_runs_initially_and_after_configuration_changes_but_not_for_backup_history(): void
    {
        $this->freezeBackupTime('2026-12-31 05:00:00');
        $artifact = $this->artifact();
        $user = User::factory()->create();
        DB::table('notification_settings')->where('id', 1)->update([
            'enabled' => true, 'bot_token' => 'synthetic-token', 'chat_id' => 'synthetic-chat',
        ]);
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => false, 'copy_system' => true,
        ]);
        $archive = Mockery::mock(SystemBackupArchive::class);
        $archive->shouldReceive('create')->times(3)->andReturnUsing(function (): string {
            $path = tempnam($this->root, 'system-');
            file_put_contents($path, 'synthetic-encrypted-archive');

            return $path;
        });
        $this->app->instance(SystemBackupArchive::class, $archive);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->times(6)->with(['action' => 'status'])
            ->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->times(3)->withArgs(fn (array $request): bool => ($request['action'] ?? null) === 'upload')
            ->andReturnUsing(fn (array $request): array => [
                'verified' => true, 'remote_path' => $request['remote_path'].'/'.$request['local_name'],
            ]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame(1, DB::table('mega_backup_copies')->where('kind', 'system')->count());
        $this->assertStringContainsString('Conteúdo: dados do painel.',
            DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%:start')->value('body'));
        $this->assertStringContainsString('1 cópia enviada e verificada. Conteúdo: dados do painel.',
            DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%:finish')->orderBy('id')->value('body'));
        DB::table('backup_executions')->where('id', $artifact->backup_execution_id)->update(['updated_at' => now()]);
        DB::table('backup_artifacts')->where('id', $artifact->id)->update(['updated_at' => now()]);
        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $user->update(['avatar_preset' => 'verde']);
        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $artifact->device->update(['name' => 'Switch Alterado']);
        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $this->freezeBackupTime('2027-01-01 06:01:00');
        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame(2, DB::table('mega_backup_copies')->where('kind', 'system')->where('status', 'verified')->count());
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', DB::table('mega_backup_settings')->where('id', 1)->value('last_system_fingerprint'));
        DB::table('mega_backup_settings')->where('id', 1)->update(['run_requested_at' => now()]);
        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame(3, DB::table('mega_backup_copies')->where('kind', 'system')->where('status', 'verified')->count());
    }

    public function test_configuration_fingerprint_detects_new_and_deleted_credentials(): void
    {
        $artifact = $this->artifact();
        $fingerprint = app(MegaSystemFingerprint::class);
        $before = $fingerprint->current();
        $credential = new Credential([
            'device_id' => $artifact->device_id, 'name' => 'Nova credencial',
            'type' => 'ssh', 'username' => 'novo', 'is_active' => true,
        ]);
        $credential->secret = 'segredo-sintetico';
        $credential->save();

        $this->assertNotSame($before, $fingerprint->current());
        $credential->delete();
        $this->assertSame($before, $fingerprint->current());
    }

    public function test_urgent_credential_change_is_sent_after_short_debounce(): void
    {
        $this->freezeBackupTime('2026-12-31 05:00:00');
        $artifact = $this->artifact();
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => false, 'copy_system' => true, 'scheduled_time' => '06:00',
        ]);
        $archive = Mockery::mock(SystemBackupArchive::class);
        $archive->shouldReceive('create')->twice()->andReturnUsing(function (): string {
            $path = tempnam($this->root, 'system-');
            file_put_contents($path, 'synthetic-encrypted-archive');

            return $path;
        });
        $this->app->instance(SystemBackupArchive::class, $archive);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->times(3)->with(['action' => 'status'])
            ->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->twice()->withArgs(fn (array $request): bool => ($request['action'] ?? null) === 'upload')
            ->andReturnUsing(fn (array $request): array => [
                'verified' => true, 'remote_path' => $request['remote_path'].'/'.$request['local_name'],
            ]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->freezeBackupTime('2026-12-31 05:05:00');
        $credential = new Credential(['device_id' => $artifact->device_id, 'name' => 'Novo acesso',
            'type' => 'ssh', 'username' => 'backup', 'is_active' => true]);
        $credential->secret = 'segredo-sintetico';
        $credential->save();
        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $this->freezeBackupTime('2026-12-31 05:11:00');
        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame(2, DB::table('mega_backup_copies')->where('kind', 'system')->where('status', 'verified')->count());
    }

    public function test_existing_fingerprint_is_rebased_without_upload_after_upgrade(): void
    {
        $user = User::factory()->create(['avatar_preset' => 'verde']);
        $fingerprint = app(MegaSystemFingerprint::class);
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => false, 'copy_system' => true,
        ]);
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'last_system_fingerprint' => $fingerprint->previousFormat(),
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])
            ->andReturn(['email' => 'teste@example.com']);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame($fingerprint->current(),
            DB::table('mega_backup_settings')->where('id', 1)->value('last_system_fingerprint'));
        $this->assertSame($fingerprint->urgent(),
            DB::table('mega_backup_settings')->where('id', 1)->value('last_urgent_fingerprint'));
        $this->assertDatabaseCount('mega_backup_copies', 0);
        $user->update(['avatar_preset' => 'rosa']);
        $this->assertSame($fingerprint->current(),
            DB::table('mega_backup_settings')->where('id', 1)->value('last_system_fingerprint'));
    }

    public function test_changes_not_yet_copied_before_upgrade_do_not_wait_for_daily_schedule(): void
    {
        $this->freezeBackupTime('2026-12-31 05:00:00');
        $artifact = $this->artifact();
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => false, 'copy_system' => true, 'scheduled_time' => '06:00',
        ]);
        $fingerprint = app(MegaSystemFingerprint::class);
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'last_system_fingerprint' => $fingerprint->previousFormat(),
        ]);
        $artifact->device->update(['name' => 'Equipamento alterado']);
        $archive = Mockery::mock(SystemBackupArchive::class);
        $archive->shouldReceive('create')->once()->andReturnUsing(function (): string {
            $path = tempnam($this->root, 'system-');
            file_put_contents($path, 'synthetic-encrypted-archive');

            return $path;
        });
        $this->app->instance(SystemBackupArchive::class, $archive);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->twice()->with(['action' => 'status'])
            ->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->once()->withArgs(fn (array $request): bool => ($request['action'] ?? null) === 'upload')
            ->andReturnUsing(fn (array $request): array => [
                'verified' => true, 'remote_path' => $request['remote_path'].'/'.$request['local_name'],
            ]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $this->assertNull(DB::table('mega_backup_settings')->where('id', 1)->value('last_urgent_fingerprint'));
        $this->freezeBackupTime('2026-12-31 05:06:00');
        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->assertDatabaseHas('mega_backup_copies', ['kind' => 'system', 'status' => 'verified']);
    }

    public function test_mega_notification_batch_markers_do_not_change_system_fingerprint(): void
    {
        $fingerprint = app(MegaSystemFingerprint::class);
        $before = $fingerprint->current();
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'notification_batch_started_at' => now(), 'notification_batch_first_copy_id' => 123,
            'updated_at' => now(),
        ]);

        $this->assertSame($before, $fingerprint->current());
    }

    public function test_device_copy_is_encrypted_verified_and_local_artifact_remains_intact(): void
    {
        $artifact = $this->artifact();
        $artifact->original_filename = 'ce-vpn_20260905140806_mikrotik_routeros.rsc';
        $content = str_repeat("/interface bridge\nadd name=bridge1\n", 2000);
        file_put_contents($this->root.'/backups/'.$artifact->relative_path, $content);
        $artifact->size_bytes = strlen($content);
        $artifact->sha256 = hash('sha256', $content);
        $artifact->save();
        $original = file_get_contents($this->root.'/backups/'.$artifact->relative_path);
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => true, 'copy_system' => false,
        ]);
        DB::table('notification_settings')->where('id', 1)->update([
            'enabled' => true, 'bot_token' => 'synthetic-token', 'chat_id' => 'synthetic-chat',
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $encrypted = null;
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->once()->withArgs(function (array $request, int $timeout) use ($original, $artifact, &$encrypted): bool {
            if (($request['action'] ?? null) !== 'upload' || $timeout !== 2200) {
                return false;
            }
            $bytes = file_get_contents($this->root.'/stage/'.$request['local_name']);
            $encrypted = $bytes;

            return str_starts_with($bytes, 'BMDB1') && ! str_contains($bytes, $original)
                && strlen($bytes) < strlen($original)
                && str_starts_with($request['remote_path'], '/BackupManager/Switch-Teste/')
                && $request['local_name'] === 'Switch-Teste_20260905140806_mikrotik_routeros.rsc-'.$artifact->id.'.gz.bmenc'
                && preg_match('/\/\d{2}-\d{2}-\d{4}\z/', $request['remote_path']) === 1
                && hash('sha256', $bytes) === $request['sha256'] && strlen($bytes) === $request['size'];
        })->andReturnUsing(fn (array $request): array => [
            'verified' => true, 'remote_path' => $request['remote_path'].'/'.$request['local_name'],
        ]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame($original, file_get_contents($this->root.'/backups/'.$artifact->relative_path));
        $this->assertDatabaseHas('mega_backup_copies', [
            'backup_artifact_id' => $artifact->id, 'status' => 'verified', 'account_email' => 'teste@example.com',
        ]);
        $this->assertSame(2, DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%')->count());
        $this->assertDatabaseHas('notification_queue', ['title' => '☁️ Iniciando backup externo para o MEGA']);
        $this->assertDatabaseHas('notification_queue', ['title' => '☁️ Backup externo para o MEGA concluído com sucesso']);
        $this->assertStringContainsString('Conteúdo: equipamento Switch Teste.',
            DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%:start')->value('body'));
        $this->assertStringContainsString('1 cópia enviada e verificada. Conteúdo: equipamento Switch Teste.',
            DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%:finish')->value('body'));
        $this->assertSame(['.', '..'], scandir($this->root.'/stage'));
        file_put_contents($this->root.'/encrypted.gz.bmenc', $encrypted);
        app(SystemBackupArchive::class)->decryptGzipFile($this->root.'/encrypted.gz.bmenc', $this->root.'/recovered.cfg');
        $this->assertSame($original, file_get_contents($this->root.'/recovered.cfg'));
    }

    public function test_old_uncompressed_encrypted_device_copy_still_decrypts(): void
    {
        $source = $this->root.'/legacy.rsc';
        file_put_contents($source, 'legacy configuration');
        $encrypted = $this->root.'/legacy.bmenc';
        app(SystemBackupArchive::class)->encryptFile($source, $encrypted);

        app(SystemBackupArchive::class)->decryptFile($encrypted, $this->root.'/legacy-restored.rsc');
        $this->assertSame('legacy configuration', file_get_contents($this->root.'/legacy-restored.rsc'));
    }

    public function test_retention_never_deletes_latest_verified_copy(): void
    {
        $settings = DB::table('mega_backup_settings')->where('id', 1)->first();
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => false, 'copy_system' => false,
            'retention_days' => 1, 'retention_count' => 1, 'retention_enabled' => true,
        ]);
        foreach ([1, 2] as $number) {
            DB::table('mega_backup_copies')->insert([
                'kind' => 'system', 'account_email' => 'teste@example.com',
                'file_name' => "system-{$number}.bmdb",
                'remote_path' => "/BackupManager/{$settings->instance_id}/system/system-{$number}.bmdb",
                'status' => 'verified', 'verified_at' => now()->subDays($number),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->once()->with([
            'action' => 'delete', 'remote_path' => "/BackupManager/{$settings->instance_id}/system/system-2.bmdb",
        ], 130)->andReturn(['deleted' => true]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $this->assertDatabaseHas('mega_backup_copies', ['file_name' => 'system-1.bmdb', 'status' => 'verified']);
        $this->assertDatabaseHas('mega_backup_copies', ['file_name' => 'system-2.bmdb', 'status' => 'deleted']);
    }

    public function test_mega_failure_keeps_local_backup_and_schedules_retry(): void
    {
        $artifact = $this->artifact();
        $original = file_get_contents($this->root.'/backups/'.$artifact->relative_path);
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => true, 'copy_system' => false,
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->once()->withArgs(fn (array $request, int $timeout): bool => ($request['action'] ?? null) === 'upload' && $timeout === 2200)
            ->andThrow(new RuntimeException('mega_unavailable'));
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame($original, file_get_contents($this->root.'/backups/'.$artifact->relative_path));
        $this->assertDatabaseHas('mega_backup_copies', [
            'backup_artifact_id' => $artifact->id, 'status' => 'pending',
            'attempts' => 1, 'error_code' => 'mega_unavailable',
        ]);
        $this->assertSame(['.', '..'], scandir($this->root.'/stage'));
    }

    public function test_mega_failures_are_reported_only_in_the_final_batch_message(): void
    {
        $this->artifact();
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => true, 'copy_system' => false,
        ]);
        DB::table('notification_settings')->where('id', 1)->update([
            'enabled' => true, 'bot_token' => 'synthetic-token', 'chat_id' => 'synthetic-chat',
            'cooldown_minutes' => 60,
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->times(5)->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->times(5)->withArgs(fn (array $request, int $timeout): bool => ($request['action'] ?? null) === 'upload' && $timeout === 2200)
            ->andThrow(new RuntimeException('mega_unavailable'));
        $this->app->instance(MegaBridgeClient::class, $bridge);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            DB::table('mega_backup_copies')->where('status', 'pending')->update(['next_attempt_at' => now()->subMinute()]);
            $this->assertFalse(app(MegaCloudBackup::class)->runIfDue());
            $this->assertSame($attempt === 5 ? 1 : 0,
                DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%:finish')->count());
        }
        $this->assertSame(2, DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%')->count());
        $this->assertDatabaseMissing('notification_queue', ['condition_key' => 'mega-backup-failed']);
        $this->assertDatabaseHas('notification_queue', [
            'title' => '☁️ Backup externo para o MEGA concluído com falhas',
            'severity' => 'warning',
        ]);
        $this->assertStringContainsString('Motivo: O serviço MEGA não está disponível.',
            DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%:finish')->value('body'));
        $this->assertStringContainsString('Conteúdo: equipamento Switch Teste.',
            DB::table('notification_queue')->where('condition_key', 'like', 'mega:batch:%:finish')->value('body'));
    }

    public function test_mega_alert_preference_suppresses_external_copy_messages(): void
    {
        $this->artifact();
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => 'teste@example.com', 'enabled' => true,
            'copy_devices' => true, 'copy_system' => false,
        ]);
        DB::table('notification_settings')->where('id', 1)->update([
            'enabled' => true, 'bot_token' => 'synthetic-token', 'chat_id' => 'synthetic-chat',
            'alerts_mega_enabled' => false,
        ]);
        $bridge = Mockery::mock(MegaBridgeClient::class);
        $bridge->shouldReceive('call')->once()->with(['action' => 'status'])->andReturn(['email' => 'teste@example.com']);
        $bridge->shouldReceive('call')->once()->withArgs(fn (array $request): bool => ($request['action'] ?? null) === 'upload')
            ->andReturnUsing(fn (array $request): array => [
                'verified' => true, 'remote_path' => $request['remote_path'].'/'.$request['local_name'],
            ]);
        $this->app->instance(MegaBridgeClient::class, $bridge);

        $this->assertTrue(app(MegaCloudBackup::class)->runIfDue());
        $this->assertSame(0, DB::table('notification_queue')->count());
    }

    private function artifact(): BackupArtifact
    {
        $site = Site::create(['name' => 'POP Teste', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'Switch Teste',
            'management_ip' => '192.0.2.10', 'vendor' => 'MikroTik', 'is_active' => true]);
        $policy = BackupPolicy::create(['name' => 'Teste SSH', 'method' => 'ssh_pull',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        $credential = new Credential(['device_id' => $device->id, 'name' => 'SSH', 'type' => 'ssh',
            'username' => 'backup', 'is_active' => true]);
        $credential->secret = 'segredo-local';
        $credential->save();
        $association = DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $policy->id,
            'credential_id' => $credential->id, 'is_active' => true]);
        $job = BackupExecution::create(['device_backup_policy_id' => $association->id,
            'backup_policy_id' => $policy->id, 'device_id' => $device->id,
            'credential_id' => $credential->id, 'origin' => 'manual', 'status' => 'succeeded', 'attempt' => 1]);
        $relative = app(EngineJobService::class)->relativePath($job);
        $path = $this->root.'/backups/'.$relative;
        mkdir(dirname($path), 0700, true);
        $content = "/interface bridge\nadd name=bridge1\n";
        file_put_contents($path, $content);

        return BackupArtifact::create([
            'backup_execution_id' => $job->id, 'device_id' => $device->id,
            'backup_policy_id' => $policy->id, 'type' => 'config', 'storage' => 'local',
            'relative_path' => $relative, 'original_filename' => basename($relative),
            'size_bytes' => strlen($content), 'sha256' => hash('sha256', $content),
            'validated_at' => now(),
        ]);
    }

    private function freezeBackupTime(string $localTime): void
    {
        $now = CarbonImmutable::parse($localTime, 'America/Sao_Paulo')->utc();
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
    }
}
