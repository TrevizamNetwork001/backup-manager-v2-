<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OneDriveSystemBackup;
use App\Services\SystemBackupArchive;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;

class OneDriveSystemBackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
        config(['backup.onedrive_enabled' => true]);
        $this->withServerVariables(['HTTPS' => 'on']);
        URL::forceScheme('https');
    }

    public function test_admin_can_configure_personal_account_without_storing_plain_secret(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = '12345678-1234-1234-1234-123456789abc';
        $this->put(route('settings.system-backup.update'), [
            'account_type' => 'personal', 'client_id' => $id,
            'client_secret' => 'secret-example', 'scheduled_time' => '03:30',
        ])->assertRedirect();
        $row = DB::table('system_backup_settings')->where('id', 1)->first();
        $this->assertSame($id, $row->client_id);
        $this->assertNotSame('secret-example', $row->client_secret);
        $this->assertSame('secret-example', Crypt::decryptString($row->client_secret));
        $this->assertFalse((bool) $row->enabled);
        $this->get(route('settings.edit'))->assertOk()->assertSee('Conectar OneDrive')->assertDontSee('secret-example');
        $url = app(OneDriveSystemBackup::class)->authorizationUrl('state-example', route('settings.system-backup.callback'));
        $this->assertStringContainsString('Files.ReadWrite.AppFolder', $url);
        $this->assertStringContainsString('offline_access', $url);
    }

    public function test_business_account_requests_business_scope_and_only_admin_can_connect(): void
    {
        DB::table('system_backup_settings')->where('id', 1)->update([
            'account_type' => 'business', 'client_id' => '12345678-1234-1234-1234-123456789abc',
            'client_secret' => Crypt::encryptString('test-secret'),
        ]);
        $url = app(OneDriveSystemBackup::class)->authorizationUrl('state-example', route('settings.system-backup.callback'));
        $this->assertStringContainsString('Files.ReadWrite', $url);
        $this->assertStringNotContainsString('Files.ReadWrite.AppFolder', $url);
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->post(route('settings.system-backup.connect'))->assertForbidden();
    }

    public function test_validation_error_does_not_flash_microsoft_secret(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->put(route('settings.system-backup.update'), [
            'account_type' => 'personal', 'client_id' => 'invalid',
            'client_secret' => 'secret-must-not-be-flashed', 'scheduled_time' => '03:30',
        ])->assertSessionHasErrors('client_id');
        $this->assertArrayNotHasKey('client_secret', session()->getOldInput());
    }

    public function test_oauth_callback_rejects_bad_state_and_stores_refresh_token_on_valid_state(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        DB::table('system_backup_settings')->where('id', 1)->update([
            'client_id' => '12345678-1234-1234-1234-123456789abc',
            'client_secret' => Crypt::encryptString('test-secret'),
        ]);
        $redirect = $this->post(route('settings.system-backup.connect'));
        $redirect->assertRedirect();
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get(route('settings.system-backup.callback', ['state' => 'wrong', 'code' => 'code']))->assertRedirect();
        $this->assertNull(DB::table('system_backup_settings')->where('id', 1)->value('refresh_token'));

        $redirect = $this->post(route('settings.system-backup.connect'));
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        Http::fake(['login.microsoftonline.com/*' => Http::response(['refresh_token' => 'refresh-example', 'access_token' => 'access'], 200)]);
        $this->get(route('settings.system-backup.callback', ['state' => $query['state'], 'code' => 'code']))->assertRedirect();
        $stored = DB::table('system_backup_settings')->where('id', 1)->value('refresh_token');
        $this->assertSame('refresh-example', Crypt::decryptString($stored));
    }

    public function test_archive_round_trip_and_wrong_key_rejected(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'bm-source-');
        $encrypted = tempnam(sys_get_temp_dir(), 'bm-encrypted-');
        $output = sys_get_temp_dir().'/bm-output-'.bin2hex(random_bytes(8));
        file_put_contents($source, random_bytes(1100000));
        try {
            $archive = app(SystemBackupArchive::class);
            $archive->encryptFile($source, $encrypted);
            $this->assertNotSame(hash_file('sha256', $source), hash_file('sha256', $encrypted));
            $archive->decryptFile($encrypted, $output);
            $this->assertSame(hash_file('sha256', $source), hash_file('sha256', $output));
            unlink($output);
            config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
            $archive->decryptFile($encrypted, $output, 'base64:'.base64_encode(str_repeat('k', 32)));
            $this->assertSame(hash_file('sha256', $source), hash_file('sha256', $output));
            unlink($output);
            $this->expectException(\RuntimeException::class);
            $archive->decryptFile($encrypted, $output);
        } finally {
            @unlink($source);
            @unlink($encrypted);
            @unlink($output);
        }
    }

    public function test_upload_checks_final_size_before_marking_success(): void
    {
        $archiveFile = tempnam(sys_get_temp_dir(), 'bm-test-');
        file_put_contents($archiveFile, 'encrypted-archive');
        $archive = Mockery::mock(SystemBackupArchive::class);
        $archive->shouldReceive('create')->once()->andReturn($archiveFile);
        $this->app->instance(SystemBackupArchive::class, $archive);
        DB::table('system_backup_settings')->where('id', 1)->update([
            'client_id' => '12345678-1234-1234-1234-123456789abc',
            'client_secret' => Crypt::encryptString('test-secret'),
            'refresh_token' => Crypt::encryptString('refresh-example'),
            'enabled' => true,
        ]);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'access', 'refresh_token' => 'next-refresh'], 200),
            'graph.microsoft.com/v1.0/me/drive/special/approot' => Http::response(['id' => 'folder-id'], 200),
            'graph.microsoft.com/v1.0/me/drive/items/*' => Http::response(['uploadUrl' => 'https://sn.up.1drv.com/upload'], 200),
            'sn.up.1drv.com/*' => Http::response(['id' => 'uploaded-id', 'size' => strlen('encrypted-archive')], 201),
        ]);
        $this->assertTrue(app(OneDriveSystemBackup::class)->runIfDue(true));
        $row = DB::table('system_backup_settings')->where('id', 1)->first();
        $this->assertNotNull($row->last_success_at);
        $this->assertNull($row->last_error);
        $this->assertFalse(file_exists($archiveFile));
        $this->assertSame('next-refresh', Crypt::decryptString($row->refresh_token));
    }

    public function test_upload_with_wrong_confirmed_size_is_reported_as_failure(): void
    {
        $archiveFile = tempnam(sys_get_temp_dir(), 'bm-test-');
        file_put_contents($archiveFile, 'encrypted-archive');
        $archive = Mockery::mock(SystemBackupArchive::class);
        $archive->shouldReceive('create')->once()->andReturn($archiveFile);
        $this->app->instance(SystemBackupArchive::class, $archive);
        DB::table('system_backup_settings')->where('id', 1)->update([
            'client_id' => '12345678-1234-1234-1234-123456789abc',
            'client_secret' => Crypt::encryptString('test-secret'),
            'refresh_token' => Crypt::encryptString('refresh-example'), 'enabled' => true,
        ]);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'access'], 200),
            'graph.microsoft.com/v1.0/me/drive/special/approot' => Http::response(['id' => 'folder-id'], 200),
            'graph.microsoft.com/v1.0/me/drive/items/*' => Http::response(['uploadUrl' => 'https://sn.up.1drv.com/upload'], 200),
            'sn.up.1drv.com/*' => Http::response(['id' => 'uploaded-id', 'size' => 1], 201),
        ]);
        $this->assertFalse(app(OneDriveSystemBackup::class)->runIfDue(true));
        $row = DB::table('system_backup_settings')->where('id', 1)->first();
        $this->assertSame('upload_verification_failed', $row->last_error);
        $this->assertNull($row->last_success_at);
        $this->assertFalse(file_exists($archiveFile));
    }

    public function test_suspended_integration_is_hidden_and_cannot_send_or_authorize(): void
    {
        config(['backup.onedrive_enabled' => false]);
        $this->actingAs(User::factory()->admin()->create());
        DB::table('system_backup_settings')->where('id', 1)->update([
            'client_id' => '12345678-1234-1234-1234-123456789abc',
            'client_secret' => Crypt::encryptString('test-secret'),
            'refresh_token' => Crypt::encryptString('refresh-example'),
            'enabled' => true,
            'run_requested_at' => now(),
        ]);
        $before = DB::table('system_backup_settings')->where('id', 1)->first();
        Http::fake();

        $this->get(route('settings.edit'))->assertOk()->assertDontSee('Backup do sistema no OneDrive');
        $this->put(route('settings.system-backup.update'))->assertNotFound();
        $this->post(route('settings.system-backup.connect'))->assertNotFound();
        $this->get(route('settings.system-backup.callback'))->assertNotFound();
        $this->post(route('settings.system-backup.disconnect'))->assertNotFound();
        $this->post(route('settings.system-backup.run'))->assertNotFound();

        $this->assertNull(app(OneDriveSystemBackup::class)->runIfDue(true));
        $this->artisan('system:backup-run', ['--force' => true])->assertExitCode(0);
        Http::assertNothingSent();
        $this->assertEquals($before, DB::table('system_backup_settings')->where('id', 1)->first());
    }

    public function test_suspended_integration_has_no_scheduled_send(): void
    {
        config(['backup.onedrive_enabled' => false]);
        $scheduledCommands = collect(app(Schedule::class)->events())
            ->pluck('command')->filter();

        $this->assertFalse($scheduledCommands->contains(
            fn (string $command): bool => str_contains($command, 'system:backup-run')
        ));
    }
}
