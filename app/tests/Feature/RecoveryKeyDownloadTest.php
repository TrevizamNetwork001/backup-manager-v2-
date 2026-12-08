<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecoveryKeyDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_download_current_key_over_https_after_password_confirmation(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->withServerVariables(['HTTPS' => 'on']);
        $this->get(route('settings.edit'))->assertOk()->assertSee('Baixar chave de recuperação');

        $response = $this->post(route('settings.recovery.app-key.download'), ['current_password' => 'password']);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Disposition', 'attachment; filename="backup-manager-APP_KEY.txt"');
        $this->assertSame('APP_KEY='.config('app.key')."\n", $response->getContent());
        $this->assertDatabaseHas('audit_events', [
            'action' => 'settings.recovery.app_key_downloaded',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_other_roles_cannot_download_key(): void
    {
        $this->withServerVariables(['HTTPS' => 'on']);
        foreach (['operator', 'viewer', 'auditor'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
            if ($role === 'operator') {
                $this->get(route('settings.edit'))->assertForbidden();
            }
            $this->post(route('settings.recovery.app-key.download'), ['current_password' => 'password'])
                ->assertForbidden();
        }
        $this->assertSame(0, DB::table('audit_events')->where('action', 'settings.recovery.app_key_downloaded')->count());
    }

    public function test_wrong_password_does_not_reveal_key(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->withServerVariables(['HTTPS' => 'on']);
        $this->post(route('settings.recovery.app-key.download'), ['current_password' => 'wrong'])
            ->assertSessionHasErrors('current_password');

        $this->assertSame(0, DB::table('audit_events')->where('action', 'settings.recovery.app_key_downloaded')->count());
    }

    public function test_plain_http_does_not_reveal_key(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->withServerVariables(['HTTPS' => 'off', 'SERVER_PORT' => 80, 'HTTP_X_FORWARDED_PROTO' => 'http']);
        $this->call('POST', 'http://backup.trevizamnetwork.com.br/settings/recovery/app-key/download',
            ['current_password' => 'password'], [], [], ['HTTPS' => 'off', 'SERVER_PORT' => 80,
                'HTTP_X_FORWARDED_PROTO' => 'http'])->assertForbidden();
        $this->assertSame(0, DB::table('audit_events')->where('action', 'settings.recovery.app_key_downloaded')->count());
    }
}
