@csrf
@if($editingUser ?? false)
    @method('PUT')
@endif

@if(($createModal ?? false) || ($editModal ?? false))
    <div class="modal__body form-create-modal__body">
@endif

@if(($editModal ?? false) && session('success'))
    <div class="alert alert--success" role="status">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert--warning" role="alert">{{ $errors->first() }}</div>
@endif

<div class="user-create-grid">
    <div class="form-field">
        <label class="form-label" for="name">Nome *</label>
        <input class="form-control" id="name" name="name" type="text" value="{{ old('name', $editingUser->name ?? '') }}" maxlength="255" @error('name') aria-invalid="true" aria-describedby="user-name-error" @enderror required autofocus>
        @error('name')<span class="form-error" id="user-name-error">{{ $message }}</span>@enderror
    </div>

    <div class="form-field">
        <label class="form-label" for="email">E-mail *</label>
        <input class="form-control" id="email" name="email" type="email" value="{{ old('email', $editingUser->email ?? '') }}" maxlength="255" @error('email') aria-invalid="true" aria-describedby="user-email-error" @enderror required>
        @error('email')<span class="form-error" id="user-email-error">{{ $message }}</span>@enderror
    </div>

    <div class="form-field">
        <label class="form-label" for="role">Perfil de acesso *</label>
        <select class="form-control" id="role" name="role" @error('role') aria-invalid="true" aria-describedby="user-role-error" @enderror required>
            @foreach(\App\Support\Rbac::ROLES as $role)
                <option value="{{ $role }}" @selected(old('role', $editingUser->role ?? null) === $role)>{{ \App\Support\Rbac::roleLabel($role) }}</option>
            @endforeach
        </select>
        @error('role')<span class="form-error" id="user-role-error">{{ $message }}</span>@enderror
        <small class="form-help">Operador: equipamentos, backups e auditoria. Administrador: acesso completo.</small>
        @if(($editingUser ?? null)?->isLastActiveAdmin())
            <small class="form-help">Este é o último administrador ativo — o perfil de acesso não pode ser alterado.</small>
        @endif
    </div>

    @unless($editingUser ?? false)
    <div class="form-field">
        <label class="form-label" for="password">Senha *</label>
        <input class="form-control" id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="user-password-requirements @error('password') user-password-error @enderror" @error('password') aria-invalid="true" @enderror data-user-password required>
        <div class="user-password-requirements" id="user-password-requirements" aria-label="Requisitos da senha">
            <span data-password-check="length">8 caracteres ou mais</span>
            <span data-password-check="letter">Uma letra</span>
            <span data-password-check="number">Um número</span>
            <span data-password-check="symbol">Um caractere especial</span>
        </div>
        @error('password')<span class="form-error" id="user-password-error">{{ $message }}</span>@enderror
    </div>

    <div class="form-field user-create-span">
        <input type="hidden" name="is_active" value="0">
        <label class="switch-row user-create-switch">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))>
            <span><strong>Usuário ativo</strong><small>Usuários desativados não conseguem fazer login.</small></span>
        </label>
    </div>
    @endunless
</div>

@php
    $operatorPermissionOptions = \App\Support\Rbac::OPERATOR_PERMISSION_GROUPS;
    $selectedOperatorPermissions = old('operator_permissions_present')
        ? (array) old('operator_permissions', [])
        : (($editingUser ?? null)?->operator_permissions ?? \App\Support\Rbac::operatorAssignablePermissions());
    $operatorPermissionDescriptions = [
        'sites.view' => 'Consultar os sites e POPs cadastrados.',
        'sites.manage' => 'Adicionar e alterar sites e POPs.',
        'devices.view' => 'Consultar equipamentos e seus dados.',
        'devices.manage' => 'Adicionar e alterar equipamentos.',
        'credentials.view' => 'Consultar a lista de credenciais, sem revelar senhas.',
        'credentials.manage' => 'Adicionar, alterar e consultar segredos de credenciais.',
        'ftp.view' => 'Consultar as contas FTP cadastradas.',
        'ftp.manage' => 'Criar, alterar e consultar senhas de contas FTP.',
        'backup_policies.view' => 'Consultar as políticas de backup.',
        'backup_policies.manage' => 'Criar e alterar políticas de backup.',
        'backup_executions.view' => 'Consultar o histórico de execuções.',
        'backup_executions.run' => 'Iniciar backups manuais dos equipamentos.',
        'backup_artifacts.view' => 'Consultar os arquivos de backup disponíveis.',
        'backup_artifacts.download' => 'Baixar arquivos de backup.',
        'audit.view' => 'Consultar o histórico de ações no sistema.',
        'system_health.view' => 'Consultar a saúde dos serviços.',
        'reports.view' => 'Consultar os relatórios do sistema.',
        'reports.export' => 'Exportar os relatórios disponíveis.',
    ];
@endphp
<details class="operator-permissions" data-operator-permissions @if($errors->has('operator_permissions') || $errors->has('operator_permissions.*')) open @endif>
    <summary>
        <span class="operator-permissions__heading-icon" aria-hidden="true"><x-icon name="shield" /></span>
        <span class="operator-permissions__heading-text"><strong>Permissões de acesso do operador</strong><small>Escolha quais funções esta conta poderá usar.</small></span>
    </summary>
    <p class="operator-permissions__intro">As alterações são aplicadas ao salvar o usuário. O painel inicial sempre fica disponível; funções administrativas exigem o perfil Administrador.</p>
    <input type="hidden" name="operator_permissions_present" value="1">
    @foreach($operatorPermissionOptions as $group => $permissions)
        <fieldset class="operator-permissions__group">
            <legend>{{ $group }}</legend>
            <div class="operator-permissions__options">
                @foreach($permissions as $permission => $label)
                    <label class="operator-permissions__option">
                        <span class="operator-permissions__option-text"><strong>{{ $label }}</strong><small>{{ $operatorPermissionDescriptions[$permission] }}</small></span>
                        <input type="checkbox" name="operator_permissions[]" value="{{ $permission }}" @checked(in_array($permission, $selectedOperatorPermissions, true))>
                        <span class="operator-permissions__toggle" aria-hidden="true"></span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endforeach
    @error('operator_permissions')<span class="form-error">{{ $message }}</span>@enderror
    @error('operator_permissions.*')<span class="form-error">{{ $message }}</span>@enderror
</details>

@unless($editingUser ?? false)
<script>
(() => {
    const input = document.querySelector('[data-user-password]');
    if (!input) return;
    const requirements = input.parentElement.querySelector('[id="user-password-requirements"]');
    const update = () => {
        const value = input.value;
        const checks = {
            length: value.length >= 8,
            letter: /[\p{L}]/u.test(value),
            number: /\p{N}/u.test(value),
            symbol: /[\p{P}\p{S}]/u.test(value),
        };
        requirements.querySelectorAll('[data-password-check]').forEach(item => {
            item.dataset.met = String(checks[item.dataset.passwordCheck]);
        });
    };
    input.addEventListener('input', update);
    update();
})();
</script>
@endunless

<script>
(() => {
    const form = document.currentScript.closest('form');
    const role = form?.querySelector('[name="role"]');
    const permissions = form?.querySelector('[data-operator-permissions]');
    if (!role || !permissions) return;
    const updateVisibility = () => { permissions.hidden = role.value !== 'operator'; };
    role.addEventListener('change', updateVisibility);
    updateVisibility();
})();
</script>

@if(($createModal ?? false) || ($editModal ?? false))
    </div>
@endif

<div class="form-actions user-create-actions {{ (($createModal ?? false) || ($editModal ?? false)) ? 'modal__footer form-create-modal__footer' : '' }}">
    @if($createModal ?? false)
        <button type="button" class="btn btn--ghost" data-close-user-create>Cancelar</button>
    @elseif($editModal ?? false)
        <div class="user-edit-actions">
            <a href="{{ route('users.index') }}" class="btn btn--ghost">Cancelar</a>
            <button type="button" class="btn btn--secondary" id="open-user-password">Redefinir senha</button>
        </div>
    @else
        <a href="{{ route('users.index') }}" class="btn btn--ghost">Cancelar</a>
    @endif
    <button type="submit" class="btn btn--primary">{{ ($editingUser ?? false) ? 'Salvar alterações' : 'Cadastrar usuário' }}</button>
</div>
