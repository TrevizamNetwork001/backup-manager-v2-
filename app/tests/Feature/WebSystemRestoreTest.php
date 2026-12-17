<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WebSystemRestore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;

class WebSystemRestoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withServerVariables(['HTTPS' => 'on']);
        URL::forceScheme('https');
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_only_admin_can_access_restore_flow_over_https(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('settings.edit'))->assertOk()->assertSee('Restaurar dados do sistema')
            ->assertSee('Enviar e validar');

        $this->actingAs(User::factory()->create(['role' => 'operator']));
        $this->post(route('settings.recovery.upload'))->assertForbidden();
        $this->post(route('settings.recovery.restore'))->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->withServerVariables(['HTTPS' => 'off', 'SERVER_PORT' => 80, 'HTTP_X_FORWARDED_PROTO' => 'http']);
        $this->post(route('settings.recovery.upload'))->assertForbidden();
    }

    public function test_upload_requires_archive_and_key_without_flashing_key(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $key = 'base64:'.base64_encode(str_repeat('k', 32));
        $this->post(route('settings.recovery.upload'), [
            'archive' => UploadedFile::fake()->createWithContent('backup.bmdb', 'invalid'),
            'recovery_key' => $key,
        ])->assertSessionHasErrors('archive');
        $this->assertSame(0, DB::table('audit_events')->where('action', 'system.restore_staged')->count());
        $this->assertStringNotContainsString($key, json_encode(session()->all()));
    }

    public function test_validated_upload_is_audited_and_restore_requires_password_and_confirmation(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $key = 'base64:'.base64_encode(str_repeat('k', 32));
        $stage = ['id' => str_repeat('a', 32), 'name' => 'backup.bmdb', 'size' => 1024, 'created_at' => time()];
        $restore = Mockery::mock(WebSystemRestore::class);
        $restore->shouldReceive('stage')->once()->andReturn($stage);
        $this->app->instance(WebSystemRestore::class, $restore);

        $this->post(route('settings.recovery.upload'), [
            'archive' => UploadedFile::fake()->createWithContent('backup.bmdb', 'synthetic'),
            'recovery_key' => $key,
        ])->assertRedirect();
        $this->assertDatabaseHas('audit_events', ['action' => 'system.restore_staged', 'actor_user_id' => $user->id]);
        $this->post(route('settings.recovery.restore'), [
            'stage_id' => $stage['id'], 'current_password' => 'wrong', 'confirmation' => 'RESTAURAR',
        ])->assertSessionHasErrors('current_password');
        $this->post(route('settings.recovery.restore'), [
            'stage_id' => $stage['id'], 'current_password' => 'password', 'confirmation' => 'yes',
        ])->assertSessionHasErrors('confirmation');
        $restore->shouldReceive('restore')->never();
    }

    public function test_confirmed_restore_calls_service_then_returns_to_login(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $stageId = str_repeat('b', 32);
        $restore = Mockery::mock(WebSystemRestore::class);
        $restore->shouldReceive('restore')->once()->with($stageId)->andReturn('rollback.dump');
        $this->app->instance(WebSystemRestore::class, $restore);

        $this->post(route('settings.recovery.restore'), [
            'stage_id' => $stageId, 'current_password' => 'password', 'confirmation' => 'RESTAURAR',
        ])->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
