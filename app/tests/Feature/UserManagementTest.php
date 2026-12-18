<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\Site;
use App\Models\User;
use App\Support\Rbac;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        return $admin;
    }

    // USERS — listar, criar, editar, trocar papel, ativar/desativar, redefinir senha

    public function test_admin_can_list_users(): void
    {
        $this->admin();
        User::factory()->viewer()->create(['name' => 'Fulano']);

        $this->get(route('users.index'))->assertOk()->assertSeeText('Fulano')
            ->assertSee('aria-label="Editar usuário Fulano"', false)
            ->assertSee('aria-label="Desativar usuário Fulano"', false)
            ->assertSee('aria-label="Excluir usuário Fulano"', false);
    }

    public function test_admin_can_create_user(): void
    {
        $this->admin();

        $response = $this->post(route('users.store'), [
            'name' => 'Novo Operador', 'email' => 'novo.operador@example.com',
            'role' => Rbac::ROLE_OPERATOR, 'password' => 'ValidPassword123!', 'is_active' => '1',
        ]);

        $response->assertRedirect(route('users.index'));
        $user = User::where('email', 'novo.operador@example.com')->firstOrFail();
        $this->assertSame(Rbac::ROLE_OPERATOR, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('ValidPassword123!', $user->password));
    }

    public function test_admin_can_choose_permissions_for_one_operator(): void
    {
        $this->admin();

        $this->post(route('users.store'), [
            'name' => 'Operador Limitado', 'email' => 'limitado@example.com',
            'role' => Rbac::ROLE_OPERATOR, 'password' => 'ValidPassword123!', 'is_active' => '1',
            'operator_permissions_present' => '1',
            'operator_permissions' => ['devices.view', 'backup_executions.view'],
        ])->assertRedirect(route('users.index'));

        $user = User::where('email', 'limitado@example.com')->firstOrFail();
        $this->assertSame(['devices.view', 'backup_executions.view'], $user->operator_permissions);
        $this->assertTrue($user->hasPermission('dashboard.view'));
        $this->assertTrue($user->hasPermission('devices.view'));
        $this->assertFalse($user->hasPermission('devices.manage'));
        $this->assertFalse($user->hasPermission('ftp.view'));

        $this->actingAs($user);
        $this->get(route('devices.index'))->assertOk();
        $this->get(route('ftp.index'))->assertForbidden();
    }

    public function test_admin_can_remove_all_optional_operator_permissions_and_change_is_audited(): void
    {
        $admin = $this->admin();
        $operator = User::factory()->operator()->create();

        $this->put(route('users.update', $operator), [
            'name' => $operator->name, 'email' => $operator->email, 'role' => Rbac::ROLE_OPERATOR,
            'operator_permissions_present' => '1',
        ])->assertRedirect(route('users.index'));

        $this->assertSame([], $operator->fresh()->operator_permissions);
        $this->assertFalse($operator->fresh()->hasPermission('audit.view'));
        $this->assertDatabaseHas('audit_events', [
            'action' => 'user.permissions_changed', 'actor_user_id' => $admin->id,
            'resource_id' => (string) $operator->id,
        ]);
    }

    public function test_operator_permissions_reject_admin_actions_and_legacy_accounts_keep_existing_access(): void
    {
        $this->admin();
        $operator = User::factory()->operator()->create();
        $this->assertNull($operator->operator_permissions);
        $this->assertTrue($operator->hasPermission('ftp.manage'));
        $page = $this->get(route('users.edit', $operator))->assertOk()
            ->assertSee('Permissões de acesso do operador')
            ->assertSee('value="ftp.manage" checked', false);
        $html = new \DOMDocument;
        @$html->loadHTML($page->getContent(), LIBXML_NONET);
        $this->assertSame(1, (new \DOMXPath($html))->query('//dialog[@id="user-edit-dialog"]//details[@data-operator-permissions and not(@open)]')->length);

        $this->put(route('users.update', $operator), [
            'name' => $operator->name, 'email' => $operator->email, 'role' => Rbac::ROLE_OPERATOR,
            'operator_permissions_present' => '1',
            'operator_permissions' => ['users.manage'],
        ])->assertSessionHasErrors('operator_permissions.0');

        $this->assertNull($operator->fresh()->operator_permissions);
        $this->assertFalse($operator->fresh()->hasPermission('users.manage'));
    }

    public function test_only_admin_and_operator_can_be_assigned_to_new_users(): void
    {
        $this->admin();

        foreach ([Rbac::ROLE_VIEWER, Rbac::ROLE_AUDITOR] as $role) {
            $this->post(route('users.store'), [
                'name' => 'Conta Antiga', 'email' => 'conta.antiga@example.com',
                'role' => $role, 'password' => 'ValidPassword123!', 'is_active' => '1',
            ])->assertSessionHasErrors('role');
        }

        $this->get(route('users.index'))->assertOk()
            ->assertSee('value="admin"', false)
            ->assertSee('value="operator"', false)
            ->assertDontSee('value="viewer"', false)
            ->assertDontSee('value="auditor"', false);
    }

    public function test_new_user_password_requires_eight_characters_letters_numbers_and_special_character(): void
    {
        $this->admin();

        foreach (['Ab1!xyz', '1234567!', 'Abcdefg!', 'Abc12345'] as $password) {
            $this->post(route('users.store'), [
                'name' => 'Conta Teste', 'email' => 'conta.teste@example.com',
                'role' => Rbac::ROLE_OPERATOR, 'password' => $password,
                'password_confirmation' => $password, 'is_active' => '1',
            ])->assertSessionHasErrors('password');
        }

        $this->post(route('users.store'), [
            'name' => 'Conta Teste', 'email' => 'conta.teste@example.com',
            'role' => Rbac::ROLE_OPERATOR, 'password' => 'Abc123!x', 'is_active' => '1',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['email' => 'conta.teste@example.com']);
    }

    public function test_admin_can_edit_user_name_and_email(): void
    {
        $this->admin();
        $user = User::factory()->operator()->create();

        $this->put(route('users.update', $user), [
            'name' => 'Nome Atualizado', 'email' => $user->email, 'role' => $user->role,
        ])->assertRedirect(route('users.index'));

        $this->assertSame('Nome Atualizado', $user->fresh()->name);
    }

    public function test_admin_can_change_user_role(): void
    {
        $this->admin();
        $user = User::factory()->viewer()->create();

        $this->put(route('users.update', $user), [
            'name' => $user->name, 'email' => $user->email, 'role' => Rbac::ROLE_OPERATOR,
        ])->assertRedirect(route('users.index'));

        $this->assertSame(Rbac::ROLE_OPERATOR, $user->fresh()->role);
    }

    public function test_admin_can_disable_and_enable_user(): void
    {
        $this->admin();
        $user = User::factory()->viewer()->create(['remember_token' => 'old-remember-token']);
        DB::table('sessions')->insert([
            'id' => 'disabled-user-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);

        $this->patch(route('users.status', $user), ['is_active' => '0'])->assertRedirect(route('users.index'));
        $this->assertFalse($user->fresh()->is_active);
        $this->assertNull($user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'disabled-user-session']);
        $this->get(route('users.index'))->assertSee('aria-label="Ativar usuário '.$user->name.'"', false);

        $this->patch(route('users.status', $user), ['is_active' => '1'])->assertRedirect(route('users.index'));
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_can_reset_user_password(): void
    {
        $this->admin();
        $user = User::factory()->viewer()->create(['remember_token' => 'old-remember-token']);
        DB::table('sessions')->insert([
            'id' => 'reset-user-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);

        $this->post(route('users.reset-password', $user), [
            'password' => 'Ab1!xyz', 'password_confirmation' => 'Ab1!xyz',
        ])->assertSessionHasErrors('password');

        $this->post(route('users.reset-password', $user), [
            'password' => 'Abc123!x', 'password_confirmation' => 'Abc123!x',
        ])->assertRedirect(route('users.edit', $user));

        $this->assertTrue(Hash::check('Abc123!x', $user->fresh()->password));
        $this->assertNull($user->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'reset-user-session']);
    }

    public function test_admin_can_delete_another_user(): void
    {
        $admin = $this->admin();
        $user = User::factory()->viewer()->create();
        DB::table('sessions')->insert([
            'id' => 'deleted-user-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);

        $this->get(route('users.index'))->assertOk()
            ->assertSee('action="'.route('users.destroy', $user).'" onsubmit=', false);

        $this->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'));

        $this->get(route('users.index'))->assertOk()
            ->assertSee('data-auto-dismiss data-toast="true"', false)
            ->assertSeeText('Usuário excluído com sucesso.');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'deleted-user-session']);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'user.deleted', 'resource_id' => (string) $user->id, 'actor_user_id' => $admin->id,
        ]);
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $admin = $this->admin();
        User::factory()->admin()->create();

        $this->get(route('users.index'))->assertOk()
            ->assertDontSee('action="'.route('users.destroy', $admin).'" onsubmit=', false);

        $this->delete(route('users.destroy', $admin))
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_can_delete_another_admin_when_one_remains_active(): void
    {
        $this->admin();
        $otherAdmin = User::factory()->admin()->create();

        $this->delete(route('users.destroy', $otherAdmin))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('users', ['id' => $otherAdmin->id]);
    }

    public function test_deleting_user_preserves_ftp_audit_history(): void
    {
        $admin = $this->admin();
        $user = User::factory()->operator()->create();
        $site = Site::create(['name' => 'Lab', 'is_active' => true]);
        $device = Device::create([
            'site_id' => $site->id, 'name' => 'OLT', 'management_ip' => '192.0.2.10',
            'vendor' => 'Huawei', 'platform' => 'olt', 'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('ftp.store'), [
            'device_id' => $device->id, 'username' => 'oltteste',
            'password' => 'ValidPassword123!', 'password_confirmation' => 'ValidPassword123!',
        ])->assertOk();
        $auditId = DB::table('ftp_account_audits')->where('user_id', $user->id)->value('id');
        $this->assertNotNull($auditId);

        $this->actingAs($admin)->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('ftp_account_audits', ['id' => $auditId, 'user_id' => null]);
    }

    // PROTEÇÕES

    public function test_last_admin_cannot_be_demoted(): void
    {
        $admin = $this->admin();

        $response = $this->put(route('users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => Rbac::ROLE_OPERATOR,
        ]);

        $response->assertSessionHasErrors('role');
        $this->assertSame(Rbac::ROLE_ADMIN, $admin->fresh()->role);
    }

    public function test_last_admin_can_be_demoted_when_another_admin_exists(): void
    {
        $admin = $this->admin();
        User::factory()->admin()->create();

        $this->put(route('users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => Rbac::ROLE_OPERATOR,
        ])->assertRedirect(route('users.index'));

        $this->assertSame(Rbac::ROLE_OPERATOR, $admin->fresh()->role);
    }

    public function test_last_active_admin_model_check(): void
    {
        // With only admin holding users.manage, the "other admin disables the
        // last admin" HTTP path can never be reached (the actor themself would
        // always count as another active admin) — so this invariant is verified
        // directly against the model instead. The reachable, user-facing
        // guarantee is exercised end-to-end by test_self_disable_is_blocked below.
        $solo = User::factory()->admin()->create();
        $this->assertTrue($solo->isLastActiveAdmin());

        $second = User::factory()->admin()->create();
        $this->assertFalse($solo->fresh()->isLastActiveAdmin());
        $this->assertFalse($second->isLastActiveAdmin());

        $second->is_active = false;
        $second->save();
        $this->assertTrue($solo->fresh()->isLastActiveAdmin());
    }

    public function test_self_disable_is_blocked(): void
    {
        $admin = $this->admin();
        User::factory()->admin()->create(); // another admin, so it is not a "last admin" edge case

        $response = $this->patch(route('users.status', $admin), ['is_active' => '0']);

        $response->assertSessionHasErrors('is_active');
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_operator_cannot_manage_users(): void
    {
        $this->actingAs(User::factory()->operator()->create());
        $target = User::factory()->viewer()->create();

        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('users.create'))->assertForbidden();
        $this->post(route('users.store'), [])->assertForbidden();
        $this->get(route('users.edit', $target))->assertForbidden();
        $this->put(route('users.update', $target), [])->assertForbidden();
        $this->patch(route('users.status', $target), ['is_active' => '0'])->assertForbidden();
        $this->post(route('users.reset-password', $target), [])->assertForbidden();
        $this->delete(route('users.destroy', $target))->assertForbidden();
    }

    // AUDITORIA

    public function test_user_created_emits_audit_event_without_password(): void
    {
        $this->admin();

        $this->post(route('users.store'), [
            'name' => 'Auditado', 'email' => 'auditado@example.com', 'role' => Rbac::ROLE_OPERATOR,
            'password' => 'SuperSecret123!', 'password_confirmation' => 'SuperSecret123!', 'is_active' => '1',
        ]);

        $event = DB::table('audit_events')->where('action', 'user.created')->first();
        $this->assertNotNull($event);
        $this->assertSame('user', $event->resource_type);
        $this->assertStringNotContainsString('SuperSecret123!', $event->metadata);
        $this->assertStringNotContainsString('password', strtolower($event->metadata));
    }

    public function test_role_change_emits_audit_event_with_old_and_new_role(): void
    {
        $this->admin();
        $user = User::factory()->viewer()->create();

        $this->put(route('users.update', $user), [
            'name' => $user->name, 'email' => $user->email, 'role' => Rbac::ROLE_OPERATOR,
        ]);

        $event = DB::table('audit_events')->where('action', 'user.role_changed')->first();
        $this->assertNotNull($event);
        $metadata = json_decode($event->metadata, true);
        $this->assertSame(Rbac::ROLE_VIEWER, $metadata['old_role']);
        $this->assertSame(Rbac::ROLE_OPERATOR, $metadata['new_role']);
    }

    public function test_disable_and_enable_emit_audit_events(): void
    {
        $this->admin();
        $user = User::factory()->viewer()->create();

        $this->patch(route('users.status', $user), ['is_active' => '0']);
        $this->patch(route('users.status', $user), ['is_active' => '1']);

        $this->assertDatabaseHas('audit_events', ['action' => 'user.disabled', 'resource_id' => (string) $user->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'user.enabled', 'resource_id' => (string) $user->id]);
    }

    public function test_password_reset_emits_audit_event_without_password(): void
    {
        $this->admin();
        $user = User::factory()->viewer()->create();

        $this->post(route('users.reset-password', $user), [
            'password' => 'AnotherSecret123!', 'password_confirmation' => 'AnotherSecret123!',
        ]);

        $event = DB::table('audit_events')->where('action', 'user.password_reset')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('AnotherSecret123!', $event->metadata);
    }

    // VIEWS — botões sensíveis escondidos

    public function test_viewer_does_not_see_mutation_buttons(): void
    {
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(route('ftp.index'))->assertOk()->assertDontSee('Nova conta FTP');
        $this->get(route('sites.index'))->assertOk()->assertDontSee('Novo Site / POP');
    }

    public function test_viewer_does_not_see_administration_nav_section(): void
    {
        $this->actingAs(User::factory()->viewer()->create());

        $this->get(route('dashboard'))->assertOk()
            ->assertDontSee('Auditoria')
            ->assertDontSee('Configurações')
            ->assertDontSee(route('users.index'), false);
    }
}
