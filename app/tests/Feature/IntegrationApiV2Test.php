<?php

namespace Tests\Feature;

use App\Models\BackupArtifact;
use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Credential;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Models\IntegrationToken;
use App\Models\Site;
use App\Models\User;
use App\Services\InstanceTimezone;
use App\Services\IntegrationApiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class IntegrationApiV2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(IntegrationApiSettings::class)->save(true, ['127.0.0.1/32']);
        $this->withServerVariables(['HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1']);
    }

    public function test_scopes_separate_operational_and_administrative_reads(): void
    {
        [$old] = IntegrationToken::issue('Legacy', null, IntegrationToken::SCOPE_READ);
        [$operational] = IntegrationToken::issue('Ops', 30, IntegrationToken::SCOPE_READ_EXTENDED);
        [$admin, $record] = IntegrationToken::issue('Admin', 30, IntegrationToken::SCOPE_READ_ADMIN);

        $this->withToken($old)->getJson('/api/v2/sites')->assertForbidden();
        $this->withToken($operational)->getJson('/api/v2/sites')->assertOk();
        $this->getJson('/api/v2/admin/users')->assertForbidden();
        $this->withToken($admin)->getJson('/api/v2/admin/users')->assertOk();
        $this->getJson('/api/v2/sites')->assertOk();
        $this->postJson('/api/v2/sites', ['name' => 'No'])->assertStatus(405);
        $record->revoke();
        $this->getJson('/api/v2/admin/users')->assertUnauthorized();
    }

    public function test_api_v2_exposes_allowlisted_fields_only_and_safe_pagination_links(): void
    {
        [$plain] = IntegrationToken::issue('Ops', 30, IntegrationToken::SCOPE_READ_EXTENDED);
        $this->withToken($plain);
        $site = Site::create(['name' => 'Laboratório', 'is_active' => true]);
        foreach ([1, 2, 3] as $number) {
            Device::create([
                'site_id' => $site->id, 'name' => 'Router '.$number,
                'management_ip' => '192.0.2.'.$number, 'vendor' => 'MikroTik',
                'notes' => 'hidden-device-note', 'is_active' => true,
            ]);
        }

        $this->getJson('/api/v2/devices?per_page=2&page=2&token=hidden-query-token')
            ->assertOk()->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data')
            ->assertDontSee('hidden-query-token')->assertDontSee('hidden-device-note')
            ->assertDontSee('192.0.2.');
        $this->getJson('/api/v2/devices?per_page=101')->assertUnprocessable();
        $this->getJson('/api/v2/devices/999999')->assertNotFound();
        $this->getJson('/api/v2/capabilities')->assertOk()->assertJsonPath('data.version', 'v2');
        $this->getJson('/api/v2/reports/summary')->assertOk()->assertJsonPath('data.devices', 3);
        $this->getJson('/api/v2/backup-health')->assertOk()->assertJsonPath('data.problem_devices_total', 3);
    }

    public function test_admin_responses_exclude_email_password_audit_metadata_and_config_secrets(): void
    {
        [$plain] = IntegrationToken::issue('Admin', 30, IntegrationToken::SCOPE_READ_ADMIN);
        User::factory()->admin()->create(['name' => 'Alice', 'email' => 'hidden@example.test']);
        $this->withToken($plain);

        $this->getJson('/api/v2/admin/users')->assertOk()->assertSee('Alice')
            ->assertDontSee('hidden@example.test')->assertDontSee('password');
        $this->getJson('/api/v2/admin/audit')->assertOk()->assertDontSee('metadata')
            ->assertDontSee('ip_address');
        $this->getJson('/api/v2/admin/settings')->assertOk()->assertJsonStructure(['data' => ['timezone']])
            ->assertDontSee('integration_api_allowed_ips')->assertDontSee('bot_token');
        $this->getJson('/api/v2/admin/alerts')->assertOk();
    }

    public function test_admin_token_listing_marks_non_expiring_tokens_with_null_expiration(): void
    {
        [$plain] = IntegrationToken::issue('Admin sem prazo', null, IntegrationToken::SCOPE_READ_ADMIN);

        $this->withToken($plain)->getJson('/api/v2/admin/tokens')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Admin sem prazo')
            ->assertJsonPath('data.0.expires_at', null)
            ->assertDontSee($plain)
            ->assertDontSee('token_hash');
    }

    public function test_administrator_issues_permanent_full_access_token_from_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $response = $this->post(route('settings.integration-api.tokens.issue'), [
            'name' => 'Consulta externa', 'days' => 30, 'scope' => IntegrationToken::SCOPE_READ_EXTENDED,
        ])->assertOk();
        $this->assertMatchesRegularExpression('/bmiv2_[a-f0-9]{64}/', $response->getContent());
        $this->assertDatabaseHas('integration_tokens', ['name' => 'Consulta externa',
            'scope' => IntegrationToken::SCOPE_READ_ALL, 'expires_at' => null]);
        preg_match('/bmiv2_[a-f0-9]{64}/', $response->getContent(), $matches);
        $this->withToken($matches[0])->getJson('/api/v1/health')->assertOk();
        $this->getJson('/api/v2/sites')->assertOk();
        $this->getJson('/api/v2/admin/users')->assertOk();
    }

    public function test_token_expiration_is_shown_in_the_panel_timezone(): void
    {
        app(InstanceTimezone::class)->set('America/Sao_Paulo');
        [$plainToken, $token] = IntegrationToken::issue('Token com prazo', 30);
        $token->expires_at = '2026-12-12 19:04:00';
        $token->save();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('settings.edit', ['panel' => 'integration-api']))->assertOk()
            ->assertSee('válido até 12/12/2026 16:04')
            ->assertDontSee('válido até 12/12/2026 19:04');
        $this->view('settings.integration-token', ['token' => $token, 'plainToken' => $plainToken])
            ->assertSee('válido até 12/12/2026 16:04');
    }

    public function test_additional_panel_reads_are_paginated_and_exclude_notification_contents(): void
    {
        [$operational] = IntegrationToken::issue('Ops', 30, IntegrationToken::SCOPE_READ_EXTENDED);
        [$admin] = IntegrationToken::issue('Admin', 30, IntegrationToken::SCOPE_READ_ADMIN);
        $site = Site::create(['name' => 'Central', 'is_active' => true]);
        $device = Device::create(['site_id' => $site->id, 'name' => 'OLT', 'vendor' => 'Huawei',
            'management_ip' => '192.0.2.99', 'is_active' => true]);
        DB::table('notification_queue')->insert([
            'kind' => 'alert', 'severity' => 'warning', 'title' => 'hidden-title',
            'body' => 'hidden-message-body', 'status' => 'failed', 'attempts' => 1,
            'last_error' => 'hidden-delivery-error', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withToken($operational)->getJson('/api/v2/device-health?site_id='.$site->id.'&token=hidden-query')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.device_id', $device->id)
            ->assertDontSee('192.0.2.99')->assertDontSee('hidden-query');
        $this->getJson('/api/v2/reports/failures')->assertOk()
            ->assertJsonStructure(['data' => ['by_error_code', 'by_device']]);
        $this->getJson('/api/v2/system-health')->assertOk()
            ->assertJsonStructure(['data' => ['overall_status', 'checks']])
            ->assertDontSee('metadata');
        $this->getJson('/api/v2/ftp/integrations')->assertOk();
        $this->getJson('/api/v2/admin/notifications')->assertForbidden();

        $this->withToken($admin)->getJson('/api/v2/admin/notifications')->assertOk()
            ->assertJsonPath('data.delivery_counts.failed_last_24h', 1)->assertDontSee('bot_token');
        $this->getJson('/api/v2/admin/notifications/deliveries')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertDontSee('hidden-title')
            ->assertDontSee('hidden-message-body')->assertDontSee('hidden-delivery-error');
        $this->getJson('/api/v2/admin/telegram/backup-copies')->assertOk();
        $this->getJson('/api/v2/admin/tokens')->assertOk()->assertJsonPath('meta.total', 2)
            ->assertDontSee($operational)->assertDontSee('token_hash');
    }

    public function test_admin_can_read_operator_permissions_without_user_secrets(): void
    {
        [$admin] = IntegrationToken::issue('Admin', 30, IntegrationToken::SCOPE_READ_ADMIN);
        $user = User::factory()->operator()->create([
            'email' => 'hidden-operator@example.test',
            'operator_permissions' => ['reports.view'],
        ]);

        $this->withToken($admin)->getJson('/api/v2/admin/users/'.$user->id)
            ->assertOk()->assertJsonPath('data.operator_permissions.0', 'reports.view')
            ->assertDontSee('hidden-operator@example.test')->assertDontSee('password');
    }

    public function test_artifact_file_requires_dedicated_scope_and_integrity_check(): void
    {
        $root = sys_get_temp_dir().'/integration-artifact-'.bin2hex(random_bytes(8));
        mkdir($root, 0700);
        config()->set('backup.storage_root', $root);

        try {
            $site = Site::create(['name' => 'Central', 'is_active' => true]);
            $device = Device::create(['site_id' => $site->id, 'name' => 'OLT', 'vendor' => 'Huawei',
                'management_ip' => '192.0.2.99', 'is_active' => true]);
            $policy = BackupPolicy::create(['name' => 'Config', 'method' => 'ssh_pull',
                'artifact_mode' => 'config', 'schedule_type' => 'manual', 'is_active' => true]);
            $credential = new Credential(['device_id' => $device->id, 'name' => 'SSH',
                'type' => 'ssh', 'username' => 'backup', 'is_active' => true]);
            $credential->secret = 'test-only-secret';
            $credential->save();
            $association = DeviceBackupPolicy::create(['device_id' => $device->id,
                'backup_policy_id' => $policy->id, 'credential_id' => $credential->id, 'is_active' => true]);
            $execution = BackupExecution::create(['device_id' => $device->id,
                'backup_policy_id' => $policy->id, 'device_backup_policy_id' => $association->id,
                'credential_id' => $credential->id, 'origin' => 'manual', 'status' => 'succeeded', 'attempt' => 1]);
            $relative = $device->id.'/2026/12/05/execution-'.$execution->id.'-config.cfg';
            $path = $root.'/'.$relative;
            mkdir(dirname($path), 0700, true);
            $content = 'backup-file-with-sensitive-config';
            file_put_contents($path, $content);
            $artifact = BackupArtifact::create(['device_id' => $device->id,
                'backup_policy_id' => $policy->id, 'backup_execution_id' => $execution->id,
                'type' => 'config', 'status' => 'available', 'storage' => 'local',
                'relative_path' => $relative, 'original_filename' => 'sensitive-device-name.cfg',
                'size_bytes' => strlen($content), 'sha256' => hash('sha256', $content), 'validated_at' => now()]);
            [$extended] = IntegrationToken::issue('Ops', 30, IntegrationToken::SCOPE_READ_EXTENDED);
            [$admin] = IntegrationToken::issue('Admin', 30, IntegrationToken::SCOPE_READ_ADMIN);
            [$files, $fileToken] = IntegrationToken::issue('Files', 30, IntegrationToken::SCOPE_READ_ARTIFACTS);
            [$all] = IntegrationToken::issue('Full');
            $url = '/api/v2/artifacts/'.$artifact->id.'/download';

            $this->withToken($extended)->get($url)->assertForbidden();
            $this->withToken($admin)->get($url)->assertForbidden();
            $this->withToken($files)->get('/api/v2/admin/users')->assertForbidden();
            $this->withToken($all)->get('/api/v2/admin/users')->assertOk();
            $this->getJson('/api/v2/artifacts')->assertOk();
            $download = $this->get($url)->assertOk()->assertDownload('backup-'.$artifact->id.'.cfg')
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertSame($content, file_get_contents($download->baseResponse->getFile()->getPathname()));
            $this->withToken($all)->get($url)->assertOk();
            $this->assertStringNotContainsString('sensitive-device-name', $download->headers->get('Content-Disposition'));

            file_put_contents($path, 'tampered-file');
            $this->get($url)->assertNotFound();
            file_put_contents($path, $content);
            $artifact->update(['status' => 'deleted']);
            $this->get($url)->assertNotFound();
            $fileToken->revoke();
            $this->withToken($files)->get($url)->assertUnauthorized();
        } finally {
            File::deleteDirectory($root);
        }
    }
}
