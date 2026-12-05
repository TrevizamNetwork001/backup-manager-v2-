<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\IntegrationToken;
use App\Models\Site;
use App\Models\User;
use App\Services\IntegrationApiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        [$old] = IntegrationToken::issue('Legacy');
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

    public function test_administrator_can_issue_scoped_token_from_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $response = $this->post(route('settings.integration-api.tokens.issue'), [
            'name' => 'Consulta externa', 'days' => 30, 'scope' => IntegrationToken::SCOPE_READ_EXTENDED,
        ])->assertOk();
        $this->assertMatchesRegularExpression('/bmiv2_[a-f0-9]{64}/', $response->getContent());
        $this->assertDatabaseHas('integration_tokens', ['scope' => IntegrationToken::SCOPE_READ_EXTENDED]);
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
}
