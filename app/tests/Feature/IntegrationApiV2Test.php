<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\IntegrationToken;
use App\Models\Site;
use App\Models\User;
use App\Services\IntegrationApiSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
