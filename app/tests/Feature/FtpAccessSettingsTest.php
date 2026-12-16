<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FtpAccessSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FtpAccessSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_installer_seeds_ftp_origins_once_and_preserves_later_changes(): void
    {
        $this->artisan('ftp:acl-bootstrap', [
            'cidrs' => ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10'],
        ])->assertExitCode(0);

        $settings = app(FtpAccessSettings::class)->get();
        $this->assertSame(['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10'], $settings['cidrs']);
        $this->assertSame(1, $settings['revision']);

        $this->artisan('ftp:acl-bootstrap', ['cidrs' => ['192.0.2.0/24']])->assertExitCode(0);
        $this->assertSame($settings['cidrs'], app(FtpAccessSettings::class)->get()['cidrs']);
    }

    public function test_admin_can_save_canonical_cidrs_and_sees_pending_application(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->put(route('settings.ftp-access.update'), [
            'ftp_allowed_cidrs' => "10.2.3.4/8\n45.239.156.0/22\n10.0.0.0/8\n",
        ])->assertRedirect();

        $settings = app(FtpAccessSettings::class)->get();
        $this->assertSame(['10.0.0.0/8', '45.239.156.0/22'], $settings['cidrs']);
        $this->assertSame(1, $settings['revision']);
        $this->assertSame(0, $settings['applied_revision']);
        $this->assertSame('1', file_get_contents(storage_path('app/ftp-acl-request')));
        $this->get(route('settings.edit'))->assertOk()->assertSee('Aguardando aplicação');
        $this->get(route('settings.ftp-access.status'))->assertOk()
            ->assertJson(['applied' => false, 'revision' => 1]);

        app(FtpAccessSettings::class)->markApplied(1);
        $this->get(route('settings.ftp-access.status'))->assertOk()
            ->assertJson(['applied' => true, 'revision' => 1]);
    }

    public function test_invalid_or_unrestricted_ranges_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        foreach (['0.0.0.0/0', '45.239.156.0/33', '2001:db8::/32', 'not-an-ip'] as $input) {
            $this->put(route('settings.ftp-access.update'), ['ftp_allowed_cidrs' => $input])
                ->assertSessionHasErrors('ftp_allowed_cidrs');
        }
        $this->assertSame(0, app(FtpAccessSettings::class)->get()['revision']);
    }

    public function test_viewer_cannot_change_ftp_source_list(): void
    {
        $this->actingAs(User::factory()->viewer()->create());
        $this->put(route('settings.ftp-access.update'), ['ftp_allowed_cidrs' => '10.0.0.0/8'])
            ->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_read_ftp_access_status(): void
    {
        $this->get(route('settings.ftp-access.status'))->assertRedirect(route('login'));
    }
}
