<?php

namespace Tests\Feature;

use App\Models\BackupPolicy;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\FtpAccount;
use App\Models\Site;
use App\Models\User;
use App\Services\FtpAccountManager;
use App\Services\InstanceTimezone;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class FtpAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function device(string $name = 'OLT'): Device
    {
        $site = Site::firstOrCreate(['name' => 'Lab'], ['is_active' => true]);

        return Device::create(['site_id' => $site->id, 'name' => $name, 'management_ip' => '192.0.2.'.($name === 'OLT' ? '10' : '11'), 'vendor' => 'Huawei', 'platform' => 'olt', 'is_active' => true]);
    }

    public function test_create_once_provisioning_and_isolated_chroot(): void
    {
        $this->admin();
        $device = $this->device();
        $response = $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'oltbackup',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $account = $device->ftpAccount()->firstOrFail();
        $this->assertSame('ValidPassword123!', $account->secret);
        $this->assertLessThanOrEqual(40, strlen($account->secret));
        $response->assertSee($account->secret);
        $this->assertNotSame($account->secret, DB::table('ftp_accounts')->where('id', $account->id)->value('secret'));
        $this->get(route('ftp.show', $account))->assertOk()->assertSee('Path remoto')->assertDontSee($account->secret);
        $this->get(route('ftp.show', ['ftpAccount' => $account, 'deletion_preview' => 1]))->assertOk()->assertDontSee($account->homePath());
        $this->get(route('ftp.index'))->assertOk()->assertDontSee($account->secret);
        Artisan::call('ftp:accounts');
        $rows = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($device->id, $rows[0]['device_id']);
        $this->assertArrayNotHasKey('secret', $rows[0]);
        $second = $this->device('OLT 2');
        $this->assertSame(config('backup.ftp_root').'/accounts/'.$account->account_uuid.'/incoming', $account->homePath());
        $this->assertDatabaseHas('ftp_account_audits', ['ftp_account_id' => $account->id, 'action' => 'create']);
        $this->assertStringNotContainsString($account->secret, json_encode(DB::table('ftp_account_audits')->get()));
    }

    public function test_manual_username_and_password_are_saved(): void
    {
        $this->admin();
        $device = $this->device();
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'customolt',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $this->assertSame('customolt', $device->ftpAccount->username);
        $this->assertSame('ValidPassword123!', $device->ftpAccount->secret);
    }

    public function test_ftp_list_uses_the_panel_timezone_for_last_receipt(): void
    {
        $this->admin();
        app(InstanceTimezone::class)->set('America/Sao_Paulo');
        $device = $this->device();
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'timezoneftp',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        DB::table('ftp_received_files')->insert([
            'ftp_account_id' => $account->id, 'claim_token' => str_repeat('a', 32),
            'original_filename' => 'config.cfg', 'size_bytes' => 1024, 'status' => 'stored',
            'received_at' => '2026-12-12 19:04:22', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get(route('ftp.index'))->assertOk()
            ->assertSee('12/12/2026 16:04')
            ->assertDontSee('12/12/2026 19:04');
        $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('12/12/2026 16:04:22');
    }

    public function test_ftp_username_accepts_uppercase_and_reports_invalid_characters_in_portuguese(): void
    {
        $this->admin();
        $device = $this->device();
        $password = 'ValidPassword123!';

        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'MK-POP-VARAN',
            'password' => $password, 'password_confirmation' => $password])->assertOk();
        $this->assertSame('mk-pop-varan', $device->ftpAccount->username);

        $otherDevice = $this->device('OLT 2');
        $this->post(route('ftp.store'), ['device_id' => $otherDevice->id, 'username' => 'MK POP VARAN',
            'password' => $password, 'password_confirmation' => $password])
            ->assertSessionHasErrors(['username' => 'O usuário FTP deve começar com uma letra e conter apenas letras sem acento, números, _ ou -.']);
    }

    public function test_current_ftp_password_is_revealed_only_to_managers_on_request(): void
    {
        $device = $this->device();
        $account = new FtpAccount(['device_id' => $device->id, 'account_uuid' => (string) Str::uuid(),
            'purpose' => 'backup', 'home_layout' => 'account', 'username' => 'oltbackup', 'is_active' => true]);
        $account->secret = 'CurrentFtpPass123!';
        $account->save();
        $url = route('ftp.secret.reveal', $account);

        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->viewer()->create());
        $this->get(route('ftp.show', $account))->assertOk()
            ->assertDontSee('Mostrar acesso FTP')->assertDontSee('CurrentFtpPass123!');
        $this->postJson($url)->assertForbidden();

        $manager = User::factory()->operator()->create();
        $this->actingAs($manager);
        $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('Mostrar acesso FTP')->assertDontSee('CurrentFtpPass123!');
        $this->postJson($url)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('username', 'oltbackup')
            ->assertJsonPath('secret', 'CurrentFtpPass123!');

        $event = DB::table('audit_events')->where('action', 'ftp.account.secret_revealed')->first();
        $this->assertSame($manager->id, $event->actor_user_id);
        $this->assertSame((string) $account->id, $event->resource_id);
        $this->assertStringNotContainsString('CurrentFtpPass123!', $event->metadata);
    }

    public function test_sync_failure_does_not_invalidate_provisioned_account_after_status_update(): void
    {
        $this->admin();
        $device = $this->device();
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'statusonly',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        DB::table('ftp_accounts')->where('id', $account->id)->update([
            'provisioned_at' => now()->subMinute(), 'updated_at' => now(),
        ]);

        Artisan::call('ftp:sync-failed');
        $this->assertNull($account->fresh()->sync_error);

        DB::table('ftp_accounts')->where('id', $account->id)->update(['provisioned_at' => null]);
        Artisan::call('ftp:sync-failed');
        $this->assertNotNull($account->fresh()->sync_error);
    }

    public function test_provisioned_router_account_is_not_ready_without_a_policy(): void
    {
        $this->admin();
        $device = $this->device();
        $device->update(['vendor' => 'MikroTik', 'platform' => 'network']);
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'routerftp',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        DB::table('ftp_accounts')->where('id', $account->id)->update(['provisioned_at' => now(), 'sync_error' => null]);
        $device->deviceBackupPolicies()->delete();

        $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('Política ftp_push</dt><dd>Ausente', false)
            ->assertDontSee('Conta apta para receber backups.');
        $this->assertDatabaseCount('backup_executions', 0);
        $this->assertDatabaseCount('backup_artifacts', 0);
    }

    public function test_zte_account_explains_missing_policy_and_quarantined_receipt(): void
    {
        $this->admin();
        $device = $this->device();
        $device->update(['vendor' => 'ZTE']);
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'ztebackup',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk()
            ->assertDontSee('Falta vincular a política de backup ao equipamento.');
        $account = $device->ftpAccount()->firstOrFail();
        $device->deviceBackupPolicies()->delete();
        DB::table('ftp_accounts')->where('id', $account->id)->update(['provisioned_at' => now()]);
        DB::table('ftp_received_files')->insert(['ftp_account_id' => $account->id,
            'claim_token' => str_repeat('a', 32), 'original_filename' => 'startrun.dat', 'size_bytes' => 1024,
            'status' => 'quarantined', 'error_code' => 'missing_backup_policy',
            'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('Falta vincular uma política FTP Push ativa ao equipamento.')
            ->assertSee(route('devices.index').'#device-policy-'.$device->id)
            ->assertSee('Falta vincular uma política de backup FTP ao equipamento.')
            ->assertDontSee('Conta apta para receber backups.');
        $this->post(route('ftp.reprocess', $account))->assertSessionHasErrors('account');
        $this->assertNull(DB::table('ftp_received_files')->where('ftp_account_id', $account->id)->value('reprocess_requested_at'));

        $policy = BackupPolicy::create(['name' => 'ZTE FTP', 'method' => 'ftp_push',
            'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
        DeviceBackupPolicy::create(['device_id' => $device->id, 'backup_policy_id' => $policy->id,
            'credential_id' => null, 'is_active' => true]);
        $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('Conta apta para receber backups.')
            ->assertDontSee('Falta vincular uma política FTP Push ativa ao equipamento.')
            ->assertSee('permanecem em quarentena até você solicitar o reprocessamento')
            ->assertSee('Reprocessar arquivos')
            ->assertSee('Falta vincular uma política de backup FTP ao equipamento.');
        Artisan::call('ftp:reprocess-requests');
        $requests = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(0, $requests, 'um arquivo em quarentena não deve ser reprocessado sem pedido');
        $this->assertNull(DB::table('ftp_received_files')->where('ftp_account_id', $account->id)->value('reprocess_requested_at'));
        $this->post(route('ftp.reprocess', $account))->assertRedirect(route('ftp.show', $account));
        $this->assertNotNull(DB::table('ftp_received_files')->where('ftp_account_id', $account->id)->value('reprocess_requested_at'));
        Artisan::call('ftp:reprocess-requests');
        $requests = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(1, $requests);
        $this->assertSame($account->id, $requests[0]['account_id']);
        Artisan::call('ftp:reprocess-ack', ['id' => $requests[0]['id'], 'token' => $requests[0]['token']]);
        $this->assertNull(DB::table('ftp_received_files')->where('ftp_account_id', $account->id)->value('reprocess_requested_at'));
        Artisan::call('ftp:reprocess-requests');
        $this->assertSame([], json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
        Artisan::call('ftp:receipt', [
            'account' => $account->id, 'token' => $requests[0]['token'],
            'filename' => 'n'.rtrim(strtr(base64_encode('startrun.dat'), '+/', '-_'), '='),
            'received' => $requests[0]['received_at'], 'status' => 'stored', 'size' => 1024,
            'hash' => str_repeat('b', 64), 'path' => 'OLT/startrun.dat', 'error' => '-',
        ]);
        $this->assertDatabaseHas('ftp_received_files', [
            'ftp_account_id' => $account->id, 'status' => 'stored', 'error_code' => null,
        ]);
    }

    public function test_zte_receipts_show_two_backup_sends_as_two_collapsed_groups(): void
    {
        $this->admin();
        $device = $this->device();
        $device->update(['vendor' => 'ZTE']);
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'ztegroups',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        $start = now()->subHour()->startOfSecond();
        foreach ([0, 240] as $sendOffset) {
            foreach (['startrun.dat', 'startrun.sav', 'patch.cfg'] as $index => $filename) {
                DB::table('ftp_received_files')->insert([
                    'ftp_account_id' => $account->id, 'claim_token' => bin2hex(random_bytes(16)),
                    'original_filename' => $filename, 'size_bytes' => 1024,
                    'status' => 'stored', 'relative_path' => 'OLT/'.$sendOffset.'/'.$filename,
                    'received_at' => $start->copy()->addSeconds($sendOffset + $index * 4),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        $response = $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('Envios FTP da OLT')
            ->assertSee('3 arquivos · Armazenado')
            ->assertDontSee('Recebimentos recentes');
        $this->assertSame(2, substr_count($response->getContent(), '<strong>Envio de '));
    }

    public function test_zte_receipts_hide_patch_oam_text_files_but_show_other_rejections(): void
    {
        $this->admin();
        $device = $this->device();
        $device->update(['vendor' => 'ZTE']);
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'zteinterleaved',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        $start = now()->subHour()->startOfSecond();
        foreach (['startrun.dat', 'startrun.sav', 'cfg_patchCfgForOam.txt', 'cfg_patchcfgforoam.txt', 'patch.cfg', 'other.txt'] as $index => $filename) {
            $rejected = str_ends_with($filename, '.txt');
            DB::table('ftp_received_files')->insert([
                'ftp_account_id' => $account->id, 'claim_token' => bin2hex(random_bytes(16)),
                'original_filename' => $filename, 'size_bytes' => $rejected ? 2 : 1024,
                'status' => $rejected ? 'quarantined' : 'stored',
                'relative_path' => $rejected ? null : 'OLT/'.$filename,
                'error_code' => $rejected ? 'invalid_file' : null,
                'received_at' => $start->copy()->addSeconds($index * 3),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $response = $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('3 arquivos · Armazenado')
            ->assertSee('1 arquivo · Em quarentena')
            ->assertSee('other.txt')
            ->assertDontSee('cfg_patchCfgForOam.txt')
            ->assertDontSee('cfg_patchcfgforoam.txt')
            ->assertSee('Extensão não aceita para backup ZTE. Use .cfg, .dat, .sav ou .zip.');
        $this->assertSame(2, substr_count($response->getContent(), '<strong>Envio de '));
        $this->assertSame(1, substr_count($response->getContent(), '1 arquivo · Em quarentena'));
        $this->assertDatabaseCount('ftp_received_files', 6);
    }

    public function test_zte_c600_single_file_sends_are_not_labeled_incomplete(): void
    {
        $this->admin();
        $device = $this->device();
        $device->update(['vendor' => 'ZTE', 'model' => 'ZXA10 C600']);
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'username' => 'ztecentro',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        foreach (['startrun.dat', 'startrun.sav', 'patch.cfg'] as $index => $filename) {
            DB::table('ftp_received_files')->insert([
                'ftp_account_id' => $account->id, 'claim_token' => bin2hex(random_bytes(16)),
                'original_filename' => $filename, 'size_bytes' => 860694,
                'status' => 'stored', 'relative_path' => 'OLT/'.$filename,
                'received_at' => now()->subMinutes(15 - $index * 4),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $response = $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('1 arquivo · Armazenado')
            ->assertDontSee('Incompleto')
            ->assertDontSee('de 3 arquivos');
        $this->assertSame(3, substr_count($response->getContent(), '1 arquivo · Armazenado'));
    }

    public function test_new_accounts_reject_automatic_username_and_missing_username(): void
    {
        $this->admin();
        $device = $this->device();
        $password = 'ValidPassword123!';
        $this->post(route('ftp.store'), ['device_id' => $device->id, 'mode' => 'automatic',
            'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('mode');
        $this->post(route('ftp.store'), ['device_id' => $device->id,
            'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('username');
        $this->assertDatabaseCount('ftp_accounts', 0);
        $generated = app(FtpAccountManager::class)->generatedPassword();
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/D', $generated);
    }

    public function test_duplicate_username_and_device_are_rejected(): void
    {
        $this->admin();
        $first = $this->device();
        $second = $this->device('OLT 2');
        $data = ['username' => 'shareduser', 'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'];
        $this->post(route('ftp.store'), ['device_id' => $first->id] + $data)->assertOk();
        $this->post(route('ftp.store'), ['device_id' => $second->id] + array_replace($data, ['username' => 'SHAREDUSER']))
            ->assertSessionHasErrors(['username' => 'Este usuário FTP já está em uso. Escolha outro nome.']);
        $this->post(route('ftp.store'), ['device_id' => $first->id, 'username' => 'otheruser',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'])->assertSessionHasErrors('device_id');
        $this->assertDatabaseCount('ftp_accounts', 1);
    }

    public function test_duplicate_ftp_account_error_is_visible_in_creation_dialog(): void
    {
        $this->admin();
        $device = $this->device();
        $payload = ['device_id' => $device->id, 'username' => 'oltbackup',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!'];
        $this->post(route('ftp.store'), $payload)->assertOk();

        $this->from(route('ftp.index'))->followingRedirects()
            ->post(route('ftp.store'), array_replace($payload, ['username' => 'otheruser']))
            ->assertOk()->assertSee('Este equipamento já possui uma conta FTP.')
            ->assertSee('dialog.showModal();', false);
        $this->assertDatabaseCount('ftp_accounts', 1);
    }

    public function test_manual_password_validation_rotation_status_and_audit(): void
    {
        $this->admin();
        $device = $this->device();
        $manual = ['device_id' => $device->id, 'username' => 'oltbackup', 'password' => 'SecurePass123!', 'password_confirmation' => 'SecurePass123!'];
        $this->post(route('ftp.store'), array_replace($manual, ['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $this->post(route('ftp.store'), array_replace($manual, ['password' => str_repeat('a', 41), 'password_confirmation' => str_repeat('a', 41)]))->assertSessionHasErrors('password');
        $this->post(route('ftp.store'), $manual)->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        DB::table('ftp_accounts')->where('id', $account->id)->update(['provisioned_at' => now(), 'sync_error' => 'Falha de sincronização']);
        $this->get(route('ftp.show', $account))->assertSee('Falha de sincronização');
        $this->post(route('ftp.rotate', $account), ['password' => 'RotatedPass123!', 'password_confirmation' => 'RotatedPass123!'])->assertOk()->assertSee('RotatedPass123!')->assertDontSee('SecurePass123!');
        $this->assertSame('RotatedPass123!', $account->fresh()->secret);
        $this->assertNull($account->fresh()->provisioned_at);
        $this->get(route('ftp.show', $account))->assertDontSee('RotatedPass123!')->assertSee('aguardando novo recebimento');
        $this->patch(route('ftp.status', $account), ['is_active' => 0])->assertRedirect();
        $this->assertFalse($account->fresh()->is_active);
        $this->patch(route('ftp.status', $account), ['is_active' => 1])->assertRedirect();
        $this->assertTrue($account->fresh()->is_active);
        $this->assertSame(['create', 'rotate', 'disable', 'enable'], DB::table('ftp_account_audits')->orderBy('id')->pluck('action')->all());
        $this->assertStringNotContainsString('RotatedPass123!', json_encode(DB::table('ftp_account_audits')->get()));
    }

    public function test_hillstone_ftp_password_requires_letters_and_numbers_for_auto_backup(): void
    {
        $this->admin();
        $device = $this->device();
        $device->update(['vendor' => 'Hillstone', 'platform' => 'network', 'model' => 'SG-6000-E5760P']);
        $this->get(route('ftp.index'))->assertOk()->assertSee('data-vendor="Hillstone"', false);
        $payload = ['device_id' => $device->id, 'username' => 'hillstonebackup',
            'password' => 'InvalidPassword123!', 'password_confirmation' => 'InvalidPassword123!'];

        $this->post(route('ftp.store'), $payload)
            ->assertSessionHasErrors(['password' => 'No Hillstone, a senha FTP aceita apenas letras e números.']);
        $this->assertDatabaseCount('ftp_accounts', 0);

        $payload['password'] = $payload['password_confirmation'] = 'HillstoneBackupPassword1234';
        $this->post(route('ftp.store'), $payload)->assertOk();
        $account = $device->ftpAccount()->firstOrFail();
        $this->get(route('ftp.show', $account))->assertOk()
            ->assertSee('Hillstone: apenas letras e números.');

        $this->post(route('ftp.rotate', $account), [
            'password' => 'InvalidRotation123!', 'password_confirmation' => 'InvalidRotation123!',
        ])->assertSessionHasErrors(['password' => 'No Hillstone, a senha FTP aceita apenas letras e números.']);
        $this->assertSame('HillstoneBackupPassword1234', $account->fresh()->secret);

        $this->post(route('ftp.rotate', $account), [
            'password' => 'HillstoneRotatedPassword5678', 'password_confirmation' => 'HillstoneRotatedPassword5678',
        ])->assertOk();
        $this->assertSame('HillstoneRotatedPassword5678', $account->fresh()->secret);
    }

    public function test_viewer_can_see_ftp_but_cannot_manage_accounts(): void
    {
        // Under RBAC (ADMIN-2), ftp.view (read-only) is broader than the old
        // is_admin-only gate; only ftp.manage/ftp.delete remain restricted.
        $this->actingAs(User::factory()->viewer()->create());
        $this->get(route('ftp.index'))->assertOk();
        $this->post(route('ftp.store'), ['device_id' => $this->device()->id, 'mode' => 'automatic'])->assertForbidden();
    }

    public function test_file_server_is_standalone_and_backup_requires_device(): void
    {
        $this->admin();
        $password = 'ValidPassword123!';
        $data = ['purpose' => 'file_server', 'username' => 'standalone', 'password' => $password, 'password_confirmation' => $password];
        $this->post(route('ftp.store'), $data)->assertOk()->assertSee($password);
        $account = FtpAccount::where('username', 'standalone')->firstOrFail();
        $this->assertNull($account->device_id);
        $this->assertSame('file_server', $account->purpose);
        $this->assertSame(config('backup.ftp_root').'/accounts/'.$account->account_uuid.'/incoming', $account->homePath());
        $this->get(route('ftp.show', $account))->assertDontSee($password);
        $this->post(route('ftp.store'), ['purpose' => 'backup', 'username' => 'orphan', 'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('device_id');
        $this->post(route('ftp.store'), $data)->assertSessionHasErrors('username');
        $this->assertDatabaseMissing('backup_executions', ['device_id' => 0]);
    }

    public function test_standalone_receipt_history_has_no_backup_execution(): void
    {
        $this->admin();
        $password = 'ValidPassword123!';
        $this->post(route('ftp.store'), ['purpose' => 'file_server', 'username' => 'receivefiles',
            'password' => $password, 'password_confirmation' => $password])->assertOk();
        $account = FtpAccount::where('username', 'receivefiles')->firstOrFail();
        Artisan::call('ftp:receipt', ['account' => $account->id, 'token' => str_repeat('a', 32),
            'filename' => 'n'.rtrim(strtr(base64_encode('sample.bin'), '+/', '-_'), '='),
            'received' => now()->timestamp, 'status' => 'stored', 'size' => 4,
            'hash' => hash('sha256', 'data'), 'path' => 'ftp-files/'.$account->account_uuid.'/'.str_repeat('a', 32),
            'error' => '-']);
        Artisan::call('ftp:receipt', ['account' => $account->id, 'token' => str_repeat('a', 32),
            'filename' => 'n'.rtrim(strtr(base64_encode('sample.bin'), '+/', '-_'), '='),
            'received' => now()->timestamp, 'status' => 'processing', 'size' => 4,
            'hash' => '-', 'path' => '-', 'error' => 'FTP_PROCESSING_RETRY']);
        $this->assertDatabaseHas('ftp_received_files', ['claim_token' => str_repeat('a', 32), 'status' => 'stored']);
        $this->assertDatabaseCount('ftp_received_files', 1);
        $this->get(route('ftp.show', $account))->assertOk()->assertSee('sample.bin')
            ->assertSee('4 bytes')->assertSeeText('Armazenado')->assertDontSee($password);
        $this->get(route('ftp.index'))->assertOk()->assertSee('receivefiles');
        $this->assertDatabaseCount('backup_executions', 0);
    }

    public function test_ftp_pages_and_account_export_work_before_core_migration(): void
    {
        $this->admin();
        $device = $this->device();
        $account = new FtpAccount(['device_id' => $device->id, 'account_uuid' => (string) Str::uuid(),
            'home_layout' => 'legacy', 'purpose' => 'backup', 'username' => 'legacyolt', 'is_active' => true]);
        $account->secret = 'SyntheticPass123!';
        $account->save();
        Schema::drop('ftp_received_files');
        Schema::table('ftp_accounts', fn (Blueprint $table) => $table->dropUnique(['account_uuid']));
        Schema::table('ftp_accounts', fn (Blueprint $table) => $table->dropColumn(['account_uuid', 'purpose', 'home_layout']));
        $this->get(route('ftp.index'))->assertOk()->assertSee('legacyolt')
            ->assertSee('A criação de novas contas aguarda a migration FTP-CORE-1.');
        $this->get(route('ftp.show', $account))->assertOk()->assertSee('legacyolt');
        $this->post(route('ftp.store'), ['purpose' => 'backup', 'device_id' => $device->id,
            'username' => 'newolt', 'password' => 'SyntheticPass123!',
            'password_confirmation' => 'SyntheticPass123!'])->assertStatus(503);
        Artisan::call('ftp:accounts');
        $rows = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('legacy', $rows[0]['home_layout']);
        $this->assertSame(config('backup.ftp_root').'/'.$device->id.'/incoming', $rows[0]['home']);
    }
}
