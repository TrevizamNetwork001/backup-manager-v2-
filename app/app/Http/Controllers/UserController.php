<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditEvents;
use App\Support\Rbac;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $this->authorize('users.view');

        $users = User::query()->orderBy('name')->paginate(20);

        return view('users.index', compact('users'));
    }

    public function create(): View
    {
        $this->authorize('users.manage');

        return view('users.create');
    }

    public function store(Request $request, AuditEvents $audit): RedirectResponse
    {
        $this->authorize('users.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(Rbac::ROLES)],
            'password' => ['required', Password::min(8)->letters()->numbers(), 'regex:/[\p{P}\p{S}]/u', 'max:72'],
            'is_active' => ['required', 'boolean'],
        ], ['password.regex' => 'A senha precisa incluir um caractere especial.']);
        $operatorPermissions = $this->operatorPermissionsFromRequest($request, $validated['role']);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'operator_permissions' => $operatorPermissions,
            'password' => $validated['password'],
            'is_active' => $validated['is_active'],
        ]);

        $audit->record('user.created', 'user', (string) $user->id, $user->name, 'success', [
            'target_user_id' => $user->id,
            'target_user_name' => $user->name,
            'target_user_email' => $user->email,
            'new_role' => $user->role,
            'operator_permissions' => $user->operator_permissions,
            'new_status' => $user->is_active ? 'active' : 'disabled',
        ], $request->user()->id, $request->ip());

        return redirect()->route('users.index')->with('success', 'Usuário criado com sucesso.');
    }

    public function edit(User $user): View
    {
        $this->authorize('users.manage');

        $users = User::query()->orderBy('name')->paginate(20);

        return view('users.index', ['users' => $users, 'editingUser' => $user]);
    }

    public function update(Request $request, User $user, AuditEvents $audit): RedirectResponse
    {
        $this->authorize('users.manage');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(Rbac::ROLES)],
        ]);
        $operatorPermissions = $this->operatorPermissionsFromRequest($request, $validated['role'], $user);

        [$oldRole, $oldPermissions] = DB::transaction(function () use ($user, $validated, $operatorPermissions) {
            // STABILIZATION-1 (P1): lock every active-admin row before checking,
            // for the same reason as status() below — two concurrent requests
            // demoting/disabling different admins must serialize here, not both
            // see "someone else is still admin" and both proceed.
            $this->assertNotLastActiveAdminDemotion($user, $validated['role']);
            $oldRole = $user->role;
            $oldPermissions = $user->operator_permissions;
            $user->fill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'role' => $validated['role'],
                'operator_permissions' => $operatorPermissions,
            ])->save();

            return [$oldRole, $oldPermissions];
        });

        if ($oldRole !== $user->role) {
            $audit->record('user.role_changed', 'user', (string) $user->id, $user->name, 'success', [
                'target_user_id' => $user->id,
                'target_user_name' => $user->name,
                'old_role' => $oldRole,
                'new_role' => $user->role,
            ], $request->user()->id, $request->ip());
        } else {
            $audit->record('user.updated', 'user', (string) $user->id, $user->name, 'success', [
                'target_user_id' => $user->id,
                'target_user_name' => $user->name,
                'target_user_email' => $user->email,
            ], $request->user()->id, $request->ip());
        }

        if ($oldPermissions !== $user->operator_permissions) {
            $audit->record('user.permissions_changed', 'user', (string) $user->id, $user->name, 'success', [
                'target_user_id' => $user->id,
                'old_permissions' => $oldPermissions,
                'new_permissions' => $user->operator_permissions,
            ], $request->user()->id, $request->ip());
        }

        return redirect()->route('users.index')->with('success', 'Usuário atualizado com sucesso.');
    }

    /** @return list<string>|null */
    private function operatorPermissionsFromRequest(Request $request, string $role, ?User $user = null): ?array
    {
        $validated = $request->validate([
            'operator_permissions_present' => ['sometimes', Rule::in(['1'])],
            'operator_permissions' => ['sometimes', 'array'],
            'operator_permissions.*' => ['string', Rule::in(Rbac::operatorAssignablePermissions())],
        ]);

        if ($role !== Rbac::ROLE_OPERATOR) {
            return null;
        }
        if (! $request->has('operator_permissions_present')) {
            return $user?->role === Rbac::ROLE_OPERATOR ? $user->operator_permissions : null;
        }

        return array_values(array_unique($validated['operator_permissions'] ?? []));
    }

    public function status(Request $request, User $user, AuditEvents $audit): RedirectResponse
    {
        $this->authorize('users.manage');

        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        if (! $validated['is_active'] && $user->id === $request->user()->id) {
            throw ValidationException::withMessages([
                'is_active' => 'Você não pode desativar sua própria conta.',
            ]);
        }

        $oldStatus = DB::transaction(function () use ($user, $validated) {
            $this->assertNotLastActiveAdminDisable($user, $validated['is_active']);
            $oldStatus = $user->is_active ? 'active' : 'disabled';
            $user->is_active = $validated['is_active'];
            if (! $validated['is_active']) {
                $user->setRememberToken(null);
            }
            $user->save();
            if (! $validated['is_active']) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            return $oldStatus;
        });

        $audit->record($validated['is_active'] ? 'user.enabled' : 'user.disabled', 'user',
            (string) $user->id, $user->name, 'success', [
                'target_user_id' => $user->id,
                'target_user_name' => $user->name,
                'old_status' => $oldStatus,
                'new_status' => $user->is_active ? 'active' : 'disabled',
            ], $request->user()->id, $request->ip());

        return redirect()->route('users.index')
            ->with('success', $user->is_active ? 'Usuário ativado.' : 'Usuário desativado.');
    }

    public function destroy(Request $request, User $user, AuditEvents $audit): RedirectResponse
    {
        $this->authorize('users.manage');

        if ($user->id === $request->user()->id) {
            return redirect()->route('users.index')->with('warning', 'Você não pode excluir sua própria conta.');
        }

        $deleted = DB::transaction(function () use ($user, $request, $audit): bool {
            $activeAdmins = $this->lockedActiveAdmins();
            $current = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($current->role === Rbac::ROLE_ADMIN && $current->is_active &&
                $activeAdmins->where('id', '!=', $current->id)->isEmpty()) {
                return false;
            }

            DB::table('sessions')->where('user_id', $current->id)->delete();
            DB::table('password_reset_tokens')->where('email', $current->email)->delete();
            $current->delete();

            $audit->record('user.deleted', 'user', (string) $current->id, $current->name, 'success', [
                'target_user_id' => $current->id,
                'target_user_name' => $current->name,
                'target_user_email' => $current->email,
                'old_role' => $current->role,
            ], $request->user()->id, $request->ip());

            return true;
        });

        if ($deleted && $user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
        }

        return redirect()->route('users.index')->with($deleted ? 'success' : 'warning',
            $deleted ? 'Usuário excluído com sucesso.' : 'Não é possível excluir o último administrador ativo.');
    }

    /**
     * Must be called inside the same DB::transaction() that performs the
     * save. Locks every active-admin row first so two concurrent requests
     * touching different admins serialize instead of both reading "someone
     * else is still admin" before either commits (STABILIZATION-1 P1: this
     * previously let two admins disable/demote each other at the same
     * moment and leave zero active admins).
     */
    private function lockedActiveAdmins(): Collection
    {
        return User::query()->where('role', Rbac::ROLE_ADMIN)->where('is_active', true)
            ->lockForUpdate()->get(['id']);
    }

    private function assertNotLastActiveAdminDemotion(User $user, string $newRole): void
    {
        $activeAdmins = $this->lockedActiveAdmins();
        $current = User::query()->lockForUpdate()->findOrFail($user->id);
        if ($newRole !== $current->role && $current->role === Rbac::ROLE_ADMIN && $current->is_active &&
            $activeAdmins->where('id', '!=', $current->id)->isEmpty()) {
            throw ValidationException::withMessages(['role' => 'Não é possível rebaixar o último administrador ativo.']);
        }
    }

    private function assertNotLastActiveAdminDisable(User $user, bool $newActive): void
    {
        $activeAdmins = $this->lockedActiveAdmins();
        $current = User::query()->lockForUpdate()->findOrFail($user->id);
        if (! $newActive && $current->role === Rbac::ROLE_ADMIN && $current->is_active &&
            $activeAdmins->where('id', '!=', $current->id)->isEmpty()) {
            throw ValidationException::withMessages(['is_active' => 'Não é possível desativar o último administrador ativo.']);
        }
    }

    public function resetPassword(Request $request, User $user, AuditEvents $audit): RedirectResponse
    {
        $this->authorize('users.manage');

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers(), 'regex:/[\p{P}\p{S}]/u', 'max:72'],
        ], ['password.regex' => 'A senha precisa incluir um caractere especial.']);

        DB::transaction(function () use ($user, $validated) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $user->password = $validated['password'];
            $user->setRememberToken(null);
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        });

        $audit->record('user.password_reset', 'user', (string) $user->id, $user->name, 'success', [
            'target_user_id' => $user->id,
            'target_user_name' => $user->name,
        ], $request->user()->id, $request->ip());

        return redirect()->route('users.edit', $user)->with('success', 'Senha redefinida com sucesso.');
    }
}
