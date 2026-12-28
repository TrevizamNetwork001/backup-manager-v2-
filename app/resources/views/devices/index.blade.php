@extends('layouts.app')

@section('title', 'Equipamentos — Backup Manager')
@section('page-title', 'Equipamentos')
@section('page-description', 'Gerencie os equipamentos protegidos pelo Backup Manager.')

@section('page-header')
<header class="page-header">
    <div class="page-header__content">
        <h1 class="page-header__title">Equipamentos</h1>
        <p class="page-header__description">Gerencie os equipamentos protegidos pelo Backup Manager.</p>
    </div>
    <div class="page-header__actions">
        @can('devices.manage')
            <button type="button" class="btn btn--primary" data-open-device-create @disabled($sites->isEmpty())><x-icon name="add" size="sm" /> Novo equipamento</button>
        @endcan
    </div>
</header>
@endsection

@section('content')
<div class="devices-list stack">
    @if(session('success') && ! session('policy_device_id'))
        <div class="alert alert--success toast-notice" role="status" data-auto-dismiss data-toast="true">{{ session('success') }}</div>
    @endif
    @if(session('warning') && ! session('policy_device_id'))
        <div class="alert alert--warning" role="alert">{{ session('warning') }}</div>
    @endif
    @if($purgeStatus && $purgeStatus['state'] === 'pending')
        <div class="alert alert--warning" role="status">
            <strong>Exclusão em andamento: {{ $purgeStatus['name'] }}</strong>
            <p>A conta FTP está sendo revogada e os dados estão sendo removidos. Esta lista será atualizada automaticamente.</p>
            @if($purgeStatus['error'])<p>{{ $purgeStatus['error'] }}</p>@endif
        </div>
    @elseif($purgeStatus && $purgeStatus['state'] === 'completed')
        <div class="alert alert--success" role="status">Exclusão concluída: {{ $purgeStatus['name'] }} foi removido da lista de equipamentos.</div>
    @endif
    @error('association')
        <div class="alert alert--warning" role="alert">{{ $message }}</div>
    @enderror
    @if($sites->isEmpty())
        <div class="alert alert--warning" role="status">
            Nenhum Site / POP ativo está disponível.
            @can('sites.manage') <a class="link" href="{{ route('sites.create') }}">Cadastre ou ative um Site / POP</a> antes de adicionar equipamentos. @else Cadastre ou ative um Site / POP antes de adicionar equipamentos. @endcan
        </div>
    @endif

    <div class="toolbar">
        <div class="toolbar__primary">
            <span class="toolbar__count"><strong>{{ $devices->total() }}</strong> {{ $devices->total() === 1 ? 'equipamento cadastrado' : 'equipamentos cadastrados' }}</span>
        </div>
        @unless($devices->isEmpty())
            <label class="list-search">Buscar nesta página <input class="form-control" type="search" data-list-search="devices-rows" placeholder="Nome, hostname, IP, fabricante ou local"></label>
        @endunless
    </div>

    @if($devices->isEmpty())
        <div class="empty-state">
            <div class="empty-state__icon" aria-hidden="true"><x-icon name="device" /></div>
            <h2 class="empty-state__title">Nenhum equipamento cadastrado</h2>
            <p class="empty-state__description">Cadastre o primeiro equipamento para começar a estruturar a operação de backup.</p>
            @can('devices.manage')
                <div class="empty-state__actions"><button type="button" class="btn btn--secondary" data-open-device-create @disabled($sites->isEmpty())>Cadastrar primeiro equipamento</button></div>
            @endcan
        </div>
    @else
        <div class="table-shell" role="region" aria-label="Lista de equipamentos" tabindex="0">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Equipamento</th>
                        <th>Site / POP</th>
                        <th>Fabricante / Modelo</th>
                        <th>Políticas de backup</th>
                        <th>Último backup</th>
                        <th>Saúde</th>
                        <th>Status</th>
                        <th class="table-actions-column">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($devices as $device)
                        @php
                            $health = $healthByDevice->get($device->id);
                            $isPurging = $purgeStatus && $purgeStatus['state'] === 'pending' && $purgeStatus['device_id'] === $device->id;
                        @endphp
                        <tr data-list-row="devices-rows" data-search="{{ mb_strtolower($device->name.' '.$device->hostname.' '.$device->management_ip.' '.$device->vendor.' '.$device->model.' '.$device->site->name) }}">
                            <td data-label="Equipamento">
                                <div class="entity-cell">
                                    <span class="entity-cell__title">{{ $device->name }}</span>
                                    <span class="entity-cell__meta tech-value">@if($device->technicalHostnameForDisplay()){{ $device->technicalHostnameForDisplay() }} · @endif{{ $device->management_ip }}</span>
                                </div>
                            </td>
                            <td data-label="Site / POP">
                                <div class="entity-cell">
                                    <span class="entity-cell__title">{{ $device->site->name }}</span>
                                    @if($device->site->code)<span class="entity-cell__meta">{{ $device->site->code }}</span>@endif
                                </div>
                            </td>
                            <td data-label="Fabricante / Modelo">
                                <div class="entity-cell">
                                    <span class="entity-cell__title">{{ \App\Models\Device::normalizeVendor($device->vendor) }}</span>
                                    @if($device->model)<span class="entity-cell__meta">{{ $device->model }}</span>@endif
                                </div>
                            </td>
                            <td data-label="Políticas de backup">
                                <div class="entity-cell">
                                    <span class="entity-cell__title">{{ implode(' · ', $health['policy_names'] ?? []) ?: '—' }}</span>
                                </div>
                            </td>
                            <td data-label="Último backup" class="tech-value">{{ $health && $health['last_backup_at'] ? app(\App\Services\InstanceTimezone::class)->format(\Illuminate\Support\Carbon::parse($health['last_backup_at']), 'd/m/Y H:i') : '—' }}</td>
                            <td data-label="Saúde">
                                @if($health)
                                    <span class="badge badge--{{ \App\Support\HealthStatus::from($health['status'])->badgeVariant() }}">{{ $health['status'] === 'unknown' ? 'Sem backup' : \App\Support\HealthStatus::from($health['status'])->label() }}</span>
                                @else
                                    <span class="badge badge--neutral">Não avaliado</span>
                                @endif
                            </td>
                            <td data-label="Status"><span class="badge badge--{{ $isPurging ? 'warning' : ($device->is_active ? 'success' : 'neutral') }}">{{ $isPurging ? 'Excluindo' : ($device->is_active ? 'Ativo' : 'Inativo') }}</span></td>
                            <td data-label="Ações">
                                @if($isPurging)
                                    <span>Limpeza em andamento</span>
                                @else
                                <details class="row-menu"><summary>Ações</summary><div class="table-actions">
                                    @can('devices.manage')
                                        <a href="{{ route('devices.edit', $device) }}" class="btn btn--ghost btn--sm">Editar</a>
                                        @if($device->isHuaweiFtpEligible() && ! $device->ftpAccount)
                                            <button type="button" class="btn btn--ghost btn--sm" data-open-device-access="{{ $device->id }}">FTP</button>
                                        @endif
                                    @endcan
                                    @can('backup_policies.manage')
                                        <button type="button" class="btn btn--ghost btn--sm" data-open-device-policy="{{ $device->id }}">Política de backup</button>
                                    @endcan
                                    @can('backup_executions.run')
                                        @if(config('backup.a10_enabled') && $device->is_active)
                                            @foreach($device->deviceBackupPolicies as $association)
                                                @if($association->archived_at === null && $association->is_active && $association->backupPolicy?->is_active && $association->backupPolicy?->method === 'a10_system' && $association->credential?->is_active)
                                                    {{-- A execução manual do A10 fica na política (e no modal "Política de backup"); aqui só o atalho para acompanhar uma execução em andamento. --}}
                                                    @if($liveExecutionsByDevice->has($device->id))
                                                        <a href="{{ route('backup-executions.show', $liveExecutionsByDevice->get($device->id)) }}" class="btn btn--ghost btn--sm">Acompanhar backup</a>
                                                    @endif
                                                @endif
                                            @endforeach
                                        @endif
                                    @endcan
                                    @can('devices.delete')
                                        <a href="{{ route('devices.purge.preview', $device) }}" class="btn btn--ghost btn--sm table-actions__danger">Excluir equipamento</a>
                                    @endcan
                                </div></details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    <tr data-list-empty="devices-rows" hidden><td colspan="8" class="empty-table">Nenhum equipamento nesta página corresponde à busca.</td></tr>
                </tbody>
            </table>
        </div>
        @if($devices->hasPages())
            <div class="pagination-container">{{ $devices->links() }}</div>
        @endif
    @endif
</div>
@if($purgeStatus && $purgeStatus['state'] === 'pending')
<script>setTimeout(() => location.reload(), 5000);</script>
@endif
@can('devices.manage')
@foreach($devices as $device)
    @if($device->isHuaweiFtpEligible() && ! $device->ftpAccount)
    <dialog class="modal form-create-modal device-access-dialog" id="device-access-dialog-{{ $device->id }}" aria-labelledby="device-access-title-{{ $device->id }}">
        <div class="modal__surface">
            <div class="modal__header">
                <div><span class="device-access-dialog__eyebrow">BACKUP DO EQUIPAMENTO</span><h2 class="modal__title" id="device-access-title-{{ $device->id }}">Integração FTP</h2><p class="modal__description">{{ $device->name }} · {{ $device->management_ip }}</p></div>
                <button type="button" class="modal__close" data-close-device-access aria-label="Fechar"><x-icon name="close" /></button>
            </div>
            <div class="modal__body form-create-modal__body device-access-dialog__body">
                <div class="device-access-dialog__summary">
                    <span class="device-access-dialog__icon"><x-icon name="server" /></span>
                    <div>
                        <strong>{{ $device->vendor }}{{ $device->model ? ' · '.$device->model : '' }}</strong>
                        <span>{{ $device->site->name }}</span>
                    </div>
                </div>
                <section class="device-access-dialog__section" aria-label="Situação da conta FTP">
                    <div class="device-access-dialog__section-heading">
                        <h3>Conta FTP</h3>
                        <span @class(['device-access-dialog__badge', 'is-ready' => $device->ftpAccount?->is_active])>{{ $device->ftpAccount?->is_active ? 'Cadastrada' : 'Pendente' }}</span>
                    </div>
                    <p>{{ $device->ftpAccount?->is_active ? 'A conta deste equipamento está cadastrada. Revise a integração ou acompanhe a validação do próximo arquivo no assistente.' : 'Abra o assistente para criar ou ativar a conta e configurar o envio do backup.' }}</p>
                </section>
                <section class="device-access-dialog__flow" aria-labelledby="device-access-flow-{{ $device->id }}">
                    <h3 id="device-access-flow-{{ $device->id }}">O que você fará no assistente</h3>
                    <ol>
                        <li><span>01</span><div><strong>Conta e servidor</strong><small>Revise o acesso FTP e o endereço de recebimento.</small></div></li>
                        <li><span>02</span><div><strong>Configuração do equipamento</strong><small>Consulte as orientações de envio.</small></div></li>
                        <li><span>03</span><div><strong>Validação</strong><small>Confirme que o arquivo chegou e foi processado.</small></div></li>
                    </ol>
                </section>
            </div>
            <div class="modal__footer form-create-modal__footer">
                <button type="button" class="btn btn--ghost" data-close-device-access>Fechar</button>
                <a href="{{ route('devices.edit', [$device, 'olt_wizard' => 1]) }}" class="btn btn--primary">Abrir assistente FTP <x-icon name="chevron-right" /></a>
            </div>
        </div>
    </dialog>
    @endif
@endforeach
<script>
(() => {
    document.querySelectorAll('[data-open-device-access]').forEach(button => {
        const dialog = document.getElementById(`device-access-dialog-${button.dataset.openDeviceAccess}`);
        button.addEventListener('click', () => dialog.showModal());
        dialog.querySelectorAll('[data-close-device-access]').forEach(close => close.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    });
})();
</script>
<dialog class="modal form-create-modal device-form-dialog" id="device-create-dialog" aria-labelledby="device-create-title">
    <div class="modal__surface">
        <div class="modal__header">
            <div>
                <span class="device-form-dialog__eyebrow">Cadastro de equipamento</span>
                <h2 class="modal__title" id="device-create-title">Novo equipamento</h2>
                <p class="modal__description">Informe a identificação e os dados operacionais.</p>
            </div>
            <button type="button" class="modal__close" data-close-device-create aria-label="Fechar"><x-icon name="close" /></button>
        </div>
        <form method="POST" action="{{ route('devices.store') }}">
            @include('devices._form', ['createModal' => true, 'device' => null])
        </form>
    </div>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('device-create-dialog');
    document.querySelectorAll('[data-open-device-create]').forEach(button => button.addEventListener('click', () => dialog.showModal()));
    dialog.querySelectorAll('[data-close-device-create]').forEach(button => button.addEventListener('click', () => dialog.close()));
    @if ($errors->any() && ! old('policy_device_id')) dialog.showModal(); @endif
})();
</script>
@endcan
@can('backup_policies.manage')
    @foreach($devices as $device)
        @include('devices._policy_modal', [
            'device' => $device,
            'availablePolicies' => $policies->filter(fn ($policy) => ! $device->deviceBackupPolicies->contains('backup_policy_id', $policy->id)
                && $policy->supportsDevice($device)
                && ! $device->deviceBackupPolicies->contains(fn ($association) => $association->is_active && $association->backupPolicy?->is_active && $association->backupPolicy->method === $policy->method)
                && (($policy->method === 'ssh_pull' && $policy->artifact_mode === 'config'
                    && ($device->platform !== 'olt' || in_array(mb_strtolower(trim($device->vendor)), ['vsol', 'zte', 'huawei'], true))
                    && $cliCredentialsByDevice->get($device->id, collect())->contains('type', 'ssh'))
                    || ($policy->method === 'telnet_pull' && $policy->artifact_mode === 'config'
                        && $device->platform === 'olt' && mb_strtolower(trim($device->vendor)) === 'fiberhome'
                        && ($policy->fiberhome_transfer !== 'ftp' || ($device->ftpAccount?->is_active && $device->ftpAccount?->purpose === 'backup'))
                        && $cliCredentialsByDevice->get($device->id, collect())->contains('type', 'telnet'))
                    || ($policy->method === 'ftp_push' && $device->acceptsFtpPolicy($policy) && $device->ftpAccount?->is_active)
                    || ($policy->method === 'a10_system' && config('backup.a10_enabled') && $policy->artifact_mode === 'binary'
                        && $device->platform === 'network' && mb_strtolower(trim($device->vendor)) === 'a10 networks'
                        && $cliCredentialsByDevice->get($device->id, collect())->contains('type', 'ssh')))),
            'cliCredentials' => $cliCredentialsByDevice->get($device->id, collect()),
        ])
    @endforeach
<script>
(() => {
    document.querySelectorAll('[data-open-device-policy]').forEach(button => {
        const dialog = document.getElementById(`device-policy-${button.dataset.openDevicePolicy}`);
        button.addEventListener('click', () => dialog.showModal());
    });
    document.querySelectorAll('.device-policy-dialog').forEach(dialog => {
        dialog.querySelectorAll('[data-close-device-policy]').forEach(button => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
        dialog.addEventListener('close', () => {
            if (location.hash === `#${dialog.id}`) history.replaceState(null, '', location.pathname + location.search);
        });
        const form = dialog.querySelector('[data-device-policy-form]');
        if (!form) return;
        const policy = form.querySelector('[data-device-policy-select]');
        const credentialField = form.querySelector('[data-device-policy-credential-field]');
        const credential = form.querySelector('[data-device-policy-credential]');
        const addSection = dialog.querySelector('[data-device-policy-add]');
        const submit = dialog.querySelector('[data-device-policy-submit]');
        const sync = () => {
            const selected = policy.selectedOptions[0];
            const method = selected?.dataset.method;
            const credentialType = method === 'telnet_pull' ? 'telnet' : (['ssh_pull', 'a10_system'].includes(method) ? 'ssh' : null);
            form.action = selected?.dataset.storeUrl || '';
            credentialField.hidden = !credentialType;
            credential.disabled = !credentialType;
            credential.required = !!credentialType;
            credentialField.querySelector('.form-label').textContent = `Credencial ${credentialType?.toUpperCase() || ''} *`;
            for (const option of credential.options) {
                if (option.value) option.hidden = option.dataset.type !== credentialType;
            }
            if (!credentialType || credential.selectedOptions[0]?.dataset.type !== credentialType) credential.value = '';
            submit.hidden = !addSection.open;
            submit.disabled = !addSection.open || !selected?.dataset.storeUrl;
        };
        addSection.addEventListener('toggle', sync);
        policy.addEventListener('change', sync);
        sync();
    });
    const requestedDevice = @json(old('policy_device_id')) || location.hash.match(/^#device-policy-(\d+)$/)?.[1];
    if (requestedDevice) document.getElementById(`device-policy-${requestedDevice}`)?.showModal();
})();
</script>
@endcan
@endsection
