@extends('layouts.app')
@section('title', 'Conta FTP — Backup Manager')
@section('page-header')
<header class="page-header ftp-detail-header">
    <div class="page-header__content"><h1 class="page-header__title">Conta FTP: {{ $ftpAccount->username }}</h1><p class="page-header__description">Acesso e recebimentos da conta FTP.</p></div>
    <div class="page-header__actions"><span class="badge badge--{{ $ftpAccount->is_active ? 'success' : 'neutral' }}">{{ $ftpAccount->is_active ? 'Ativa' : 'Desativada' }}</span>@can('ftp.manage')<button type="button" class="btn btn--secondary" id="ftp-reveal-open" @disabled($impact['deletion_mode'])><x-icon name="eye" /> Mostrar acesso FTP</button><button type="button" class="btn btn--secondary" id="ftp-rotate-open" @disabled($impact['deletion_mode'])><x-icon name="sync" /> Rotacionar senha</button>@endcan
        <a class="btn btn--ghost" href="{{ route('ftp.index') }}">Voltar ao FTP</a>
    </div>
</header>
@endsection
@section('content')
@php
    $server = app(\App\Services\FtpServerSettings::class)->get();
    $selectedDeletionMode = old('mode');
    $readyToReceive = $isFtpBackup
        ? $accountReady && $pureDbReady && $policyReady
        : ($ftpAccount->purpose ?? 'backup') === 'file_server' && $ftpAccount->is_active && !$ftpAccount->deletion_mode
            && $ftpAccount->provisioned_at !== null && !$ftpAccount->sync_error;
    $readinessIssues = [];
    if ($ftpAccount->deletion_mode) $readinessIssues[] = 'A conta está em exclusão.';
    if (!$ftpAccount->is_active) $readinessIssues[] = 'Ative a conta FTP.';
    if ($isFtpBackup && !$ftpAccount->device->is_active) $readinessIssues[] = 'Ative o equipamento vinculado.';
    if ($ftpAccount->sync_error) $readinessIssues[] = 'Corrija a falha de sincronização da conta FTP: '.$ftpAccount->sync_error;
    elseif (!$ftpAccount->provisioned_at) $readinessIssues[] = 'Aguarde a publicação da conta no PureDB.';
    if ($isFtpBackup && !$policyReady) $readinessIssues[] = $isFiberHomeOlt
        ? 'Selecione envio FTP na política FiberHome e vincule-a ao equipamento.'
        : 'Falta vincular uma política FTP Push ativa ao equipamento. Arquivos enviados antes disso entram em quarentena e não geram backup.';
    $formatSize = static fn (int $bytes) => $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.').' MB'
        : ($bytes >= 1024 ? number_format($bytes / 1024, 1, ',', '.').' KB' : number_format($bytes, 0, ',', '.').' bytes');
@endphp
<div class="ftp-page ftp-detail-page">
@if (($ftpAccount->purpose ?? 'backup') === 'backup' && !$isFtpBackup)
    <div class="alert alert--warning" role="alert">Backup FTP deste tipo de equipamento não está implementado. O cadastro da conta não habilita a geração de execuções ou artifacts de backup.</div>
@endif
@if ($errors->any()) <div class="alert alert--warning" role="alert">{{ $errors->first() }}</div> @endif
@if (session('status')) <div class="alert" role="status">{{ session('status') }}</div> @endif
@if ($impact['deletion_mode']) <div class="alert alert--warning" role="status">Exclusão solicitada ({{ $impact['deletion_mode'] }}). Aguardando PureDB e conclusão segura. {{ $impact['deletion_error'] }}</div> @endif
@if ($impact['deletion_mode'] && $impact['safety_error']) <div class="alert alert--warning" role="alert">Preview incompleto: {{ $impact['safety_error'] }}. Exclusão bloqueada até corrigir o path.</div> @endif
@if ($impact['deletion_mode'] && $impact['unattributed_stored_files']) <div class="alert alert--warning" role="alert">{{ $impact['unattributed_stored_files'] }} arquivo(s) do servidor de arquivos sem vínculo seguro. Eles serão preservados.</div> @endif
@if ($impact['deletion_mode'] && $impact['blocker']) <div class="alert alert--warning" role="alert">{{ $impact['blocker'] }}</div> @endif
@if(!$readyToReceive && $readinessIssues && !$ftpAccount->deletion_mode)
<div class="alert alert--warning" role="alert">
    <strong>Esta conta ainda não está pronta para receber {{ $isFtpBackup ? 'backups' : 'arquivos' }}.</strong>
    <ul>
        @foreach($readinessIssues as $issue)
            <li>{{ $issue }}</li>
        @endforeach
    </ul>
    @if($isFtpBackup && !$policyReady)
        @can('backup_policies.manage')
            <a href="{{ route('devices.index').'#device-policy-'.$ftpAccount->device_id }}">Vincular política de backup ao equipamento</a>
        @endcan
    @endif
</div>
@endif
<div class="ftp-detail-stats">
    <article class="ftp-detail-stat"><span class="ftp-detail-stat__icon {{ $readyToReceive ? 'is-ready' : 'is-pending' }}"><x-icon :name="$readyToReceive ? 'check-circle' : 'alert'" /></span><div><p>Pronto para receber</p><strong>{{ $readyToReceive ? 'SIM' : 'NÃO' }}</strong><small>{{ $readyToReceive ? (($ftpAccount->purpose ?? 'backup') === 'backup' ? 'Conta apta para receber backups.' : 'Conta apta para receber arquivos.') : ($readinessIssues[0] ?? 'Confira o status e a configuração da conta.') }}</small></div></article>
    <article class="ftp-detail-stat"><span class="ftp-detail-stat__icon"><x-icon name="server" /></span><div><p>Equipamento</p><strong>{{ $ftpAccount->device?->name ?? 'Nenhum' }}</strong><small>{{ $ftpAccount->device ? 'Equipamento vinculado a esta conta.' : 'Conta sem equipamento vinculado.' }}</small></div></article>
    <article class="ftp-detail-stat"><span class="ftp-detail-stat__icon is-receipt"><x-icon name="clock" /></span><div><p>Último recebimento</p><strong>{{ $lastReceipt ? app(\App\Services\InstanceTimezone::class)->format(\Illuminate\Support\Carbon::parse($lastReceipt->received_at), 'd/m/Y H:i') : 'Nunca recebeu' }}</strong></div></article>
</div>
@if($isMikrotik)
<section class="ftp-mikrotik-setup" aria-labelledby="ftp-mikrotik-title">
    <div>
        <h2 id="ftp-mikrotik-title">Integração FTP do MikroTik</h2>
        <p>Instala a rotina por SSH e envia um backup de teste. Após a validação, ativa o envio diário no próprio MikroTik. O painel recebe e valida os arquivos.</p>
        <p id="ftp-mikrotik-status" role="status" aria-live="polite">{{ $mikrotikState['message'] }}</p>
        @if(in_array($ftpAccount->mikrotik_setup_status, ['running', 'testing', 'enabling', 'completed']) && $ftpAccount->mikrotik_schedule_time)
            <p class="ftp-mikrotik-setup__schedule">Horário programado no MikroTik: <strong>{{ $ftpAccount->mikrotik_schedule_time }}</strong> (horário local do equipamento).</p>
        @endif
    </div>
    @can('ftp.manage')
        @if(!in_array($ftpAccount->mikrotik_setup_status, ['completed', 'running', 'testing', 'enabling']) && !$ftpAccount->deletion_mode)
            <form id="ftp-mikrotik-form" method="POST" action="{{ route('ftp.mikrotik.integrate', $ftpAccount) }}">
                @csrf
                <label class="form-label" for="ftp-mikrotik-schedule-time">Horário diário do envio</label>
                <input class="form-control" id="ftp-mikrotik-schedule-time" name="schedule_time" type="time" value="{{ old('schedule_time', $ftpAccount->mikrotik_schedule_time ?: '23:00') }}" required>
                <small>Usa o horário local configurado no MikroTik.</small>
                <button class="btn btn--primary" type="submit">Integrar FTP no MikroTik</button>
            </form>
        @endif
    @endcan
</section>
@endif
@if($ftpAccount->purpose === 'backup' && $ftpAccount->credential_changed_at && (!$lastReceipt || $lastReceipt->received_at <= $ftpAccount->credential_changed_at->toDateTimeString()))<p class="alert alert--warning">{{ $isFiberHomeOlt ? 'Credencial alterada; execute um novo backup para validar o recebimento. O Backup Manager usa a nova senha automaticamente.' : 'Credencial alterada; aguardando novo recebimento. Atualize a senha no equipamento.' }}</p>@endif
@if($recoverableCount > 0)
<section class="alert alert--warning" role="status">
    <strong>{{ $recoverableCount }} arquivo(s) recebido(s) antes de vincular a política FTP.</strong>
    <p>Esses arquivos permanecem em quarentena até você solicitar o reprocessamento. O motor só recupera arquivos que puder identificar com segurança.</p>
    @can('ftp.manage')
        <form method="POST" action="{{ route('ftp.reprocess', $ftpAccount) }}">
            @csrf
            <button type="submit" class="btn btn--secondary">Reprocessar arquivos</button>
        </form>
    @endcan
</section>
@endif
@if($zteReceiptGroups !== null)
    @include('ftp._zte_receipts')
@else
<section class="ftp-detail-receipts" aria-labelledby="ftp-receipts-title"><div class="ftp-detail-receipts__heading"><h2 id="ftp-receipts-title"><x-icon name="file" /> Recebimentos recentes</h2>@if($history->count() > 5)<button type="button" class="ftp-detail-history-toggle" aria-expanded="false" aria-controls="ftp-receipts-body" hidden>Ver todos <span aria-hidden="true">→</span></button>@endif</div>@if($history->isEmpty())<p class="ftp-detail-empty">Nenhum arquivo recebido.</p>@else<div class="table-shell" role="region" aria-label="Recebimentos recentes da conta FTP" tabindex="0"><table class="data-table ftp-detail-table"><thead><tr><th>Data e hora</th><th>Arquivo</th><th>Tamanho</th><th>Status</th><th>Destino / erro</th></tr></thead><tbody id="ftp-receipts-body">@foreach($history as $item)@php($receiptTone = match ($item->status) { 'stored' => 'success', 'quarantined' => 'warning', 'failed', 'error' => 'danger', default => 'neutral' })@php($receiptDestination = $item->relative_path ?? ($item->error_code ? (\App\Support\OperationalLabels::FTP_ERRORS[$item->error_code] ?? $item->error_code) : '—'))@php($receiptFilename = $isFiberHomeOlt && $item->status === 'stored' && $item->relative_path ? basename($item->relative_path) : $item->original_filename)<tr><td data-label="Data e hora">{{ app(\App\Services\InstanceTimezone::class)->format(\Illuminate\Support\Carbon::parse($item->received_at), 'd/m/Y H:i:s') }}</td><td data-label="Arquivo">{{ $receiptFilename }}</td><td data-label="Tamanho">{{ $formatSize((int) $item->size_bytes) }}</td><td data-label="Status"><span class="ftp-receipt-status ftp-receipt-status--{{ $receiptTone }}">{{ \App\Support\OperationalLabels::FTP_STATUSES[$item->status] ?? $item->status }}</span></td><td data-label="Destino / erro"><span class="ftp-detail-destination" title="{{ $receiptDestination }}">{{ $receiptDestination }}</span></td></tr>@endforeach</tbody></table></div>@endif</section>
@endif
<div class="ftp-detail-accordions">
<details class="ftp-detail-accordion" id="ftp-account-details"><summary><x-icon name="user" /><strong>Detalhes da conta</strong><span>Usuário, finalidade, status e informações gerais.</span><x-icon name="chevron-down" class="ftp-detail-chevron" /></summary><div class="ftp-detail-accordion__body"><section class="ftp-detail-section"><h2>Identificação</h2><dl class="ftp-detail-list"><div><dt>Usuário</dt><dd><code>{{ $ftpAccount->username }}</code></dd></div><div><dt>Finalidade</dt><dd>{{ ($ftpAccount->purpose ?? 'backup') === 'backup' ? 'Backup' : 'Servidor de arquivos' }}</dd></div><div><dt>Equipamento</dt><dd>{{ $ftpAccount->device?->name ?? 'Nenhum' }}</dd></div><div><dt>Status</dt><dd>{{ $ftpAccount->is_active ? 'Ativa' : 'Desativada' }}</dd></div></dl></section>
</div></details>
<details class="ftp-detail-accordion" id="ftp-account-configuration"><summary><x-icon name="settings" /><strong>Configuração FTP</strong><span>Servidor, porta, path remoto e permissões.</span><x-icon name="chevron-down" class="ftp-detail-chevron" /></summary><div class="ftp-detail-accordion__body"><section class="ftp-detail-section"><h2>Acesso</h2><dl class="ftp-detail-list"><div><dt>Servidor</dt><dd class="tech-value">{{ $server['host'] ?: 'Não configurado' }}</dd></div><div><dt>Porta</dt><dd>21/TCP</dd></div><div><dt>Path remoto</dt><dd>/</dd></div><div><dt>Permissão</dt><dd>Perfil global do Pure-FTPd, sem ajuste por conta</dd></div></dl></section>
@if($isFtpBackup)
<section class="ftp-detail-section">
    <h2>Integração de backup FTP</h2>
    <dl class="ftp-detail-list"><div><dt>Conta FTP</dt><dd>{{ $accountReady ? 'OK' : 'Pendente' }}</dd></div><div><dt>PureDB</dt><dd>{{ $pureDbReady ? 'OK' : 'Pendente' }}</dd></div><div><dt>Política {{ $isFiberHomeOlt ? 'FiberHome Telnet + FTP' : 'ftp_push' }}</dt><dd>{{ $policyReady ? 'OK' : 'Ausente' }}</dd></div><div><dt>Pronto para receber backup</dt><dd>{{ $accountReady && $pureDbReady && $policyReady ? 'SIM' : 'NÃO' }}</dd></div></dl>
    @if($ftpAccount->sync_error)<p class="alert alert--warning" role="alert">{{ $ftpAccount->sync_error }}</p>@endif
    @can('ftp.manage')
    @if(!$policyReady && !$ftpAccount->deletion_mode && $ftpAccount->device?->isHuaweiFtpEligible())
        <form method="POST" action="{{ route('ftp.prepare', $ftpAccount) }}" id="ftp-prepare-form">
            @csrf
            <button type="submit" class="btn btn--secondary">Preparar backup FTP</button>
        </form>
    @endif
    @endcan
</section>
@endif
</div></details>
@canany(['ftp.manage', 'ftp.delete'])
<details class="ftp-detail-accordion" id="ftp-account-management"><summary><x-icon name="shield" /><strong>Gerenciar conta</strong><span>Ações administrativas para esta conta.</span><x-icon name="chevron-down" class="ftp-detail-chevron" /></summary><div class="ftp-detail-accordion__body">@can('ftp.manage')
<section class="ftp-account-actions"><div><h2>Estado da conta</h2><p>{{ $ftpAccount->is_active ? 'Desativar impede novos acessos FTP.' : 'Ativar permite novamente o acesso FTP.' }}</p></div><form method="POST" action="{{ route('ftp.status', $ftpAccount) }}">@csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $ftpAccount->is_active ? 0 : 1 }}"><button type="submit" class="btn btn--secondary" @if($impact['deletion_mode']) disabled @endif>{{ $ftpAccount->is_active ? 'Desativar conta' : 'Ativar conta' }}</button></form></section>
@endcan
@can('ftp.delete')
<section class="ftp-account-actions"><div><h2>Zona de risco</h2><p>Confira os dados vinculados antes de excluir. A revogação do PureDB será confirmada antes da remoção.</p></div><button type="button" class="btn btn--secondary" id="ftp-delete-open" @if($impact['deletion_mode']) disabled @endif>Excluir conta</button></section>
@endcan
</div></details>
@endcanany
</div>
</div>
<script>
(() => {
    const toggle = document.querySelector('.ftp-detail-history-toggle');
    if (toggle) {
        const extraRows = [...document.querySelectorAll('#ftp-receipts-body tr')].slice(5);
        extraRows.forEach(row => row.hidden = true);
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', String(expanded));
            toggle.innerHTML = expanded ? 'Ver menos <span aria-hidden="true">↑</span>' : 'Ver todos <span aria-hidden="true">→</span>';
            extraRows.forEach(row => row.hidden = !expanded);
        });
    }
})();
</script>
@if($isMikrotik)
<script>
(() => {
    const form = document.getElementById('ftp-mikrotik-form');
    const status = document.getElementById('ftp-mikrotik-status');
    const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content };
    const loginUrl = @json(route('login'));
    const request = async (url, formData = null) => {
        const response = await fetch(url, { method: 'POST', credentials: 'same-origin', headers, body: formData });
        if (response.status === 401 || response.status === 419 || (response.redirected && new URL(response.url).pathname === new URL(loginUrl, location.origin).pathname)) {
            location.replace(loginUrl);
            throw new Error('Sessão expirada. Redirecionando para o login.');
        }
        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            throw new Error(data.errors?.schedule_time?.[0] || data.errors?.integration?.[0] || data.message || 'Não foi possível completar a solicitação.');
        }
        return response.json();
    };
    const poll = async () => {
        try {
            const result = await request(@json(route('ftp.mikrotik.status', $ftpAccount)));
            status.textContent = result.message;
            if (result.status === 'completed' || result.status === 'failed') { location.reload(); return; }
            setTimeout(poll, 4000);
        } catch (error) {
            status.textContent = error.message || 'Não foi possível consultar o andamento. Atualize a página para tentar novamente.';
        }
    };
    form?.addEventListener('submit', async event => {
        event.preventDefault();
        form.querySelector('button').disabled = true;
        status.textContent = 'Conectando ao MikroTik por SSH...';
        try {
            const result = await request(form.action, new FormData(form));
            status.textContent = result.message;
            if (result.status === 'completed' || result.status === 'failed') { location.reload(); return; }
            poll();
        } catch (error) {
            status.textContent = error.message || 'Não foi possível iniciar. Atualize a página e tente novamente.';
            form.querySelector('button').disabled = false;
        }
    });
    @if(in_array($ftpAccount->mikrotik_setup_status, ['running', 'testing', 'enabling'])) poll(); @endif
})();
</script>
@endif
@can('ftp.delete')
<dialog class="modal ftp-delete-modal" id="ftp-delete-dialog" aria-labelledby="ftp-delete-title">
    <div class="modal__surface">
        <div class="modal__header ftp-delete-modal__header">
            <div>
                <p class="ftp-delete-modal__eyebrow">Gerenciar conta FTP</p>
                <h2 class="modal__title" id="ftp-delete-title">Excluir {{ $impact['account'] }}</h2>
                <p class="modal__description">Confira o impacto e escolha o que será removido.</p>
            </div>
            <button type="button" class="modal__close" data-close-delete aria-label="Fechar"><x-icon name="close" size="sm" /></button>
        </div>
        <form method="POST" action="{{ route('ftp.delete', $ftpAccount) }}">
            @csrf
            @method('DELETE')
            <div class="modal__body ftp-delete-modal__body">
                @if($errors->has('mode') || $errors->has('confirmation'))
                    <div class="alert alert--warning" role="alert" id="ftp-delete-error">
                        @foreach($errors->get('mode') as $error)<p>{{ $error }}</p>@endforeach
                        @foreach($errors->get('confirmation') as $error)<p>{{ $error }}</p>@endforeach
                    </div>
                @endif
                @if($deletionPreview && $impact['blocker'])<div class="alert alert--warning" role="alert">{{ $impact['blocker'] }}</div>@endif
                @if($deletionPreview && $impact['safety_error'])<div class="alert alert--warning" role="alert">{{ $impact['safety_error'] }}</div>@endif

                <section class="ftp-delete-summary" aria-label="Resumo da conta">
                    <div class="ftp-delete-summary__identity">
                        <strong>{{ $impact['purpose'] === 'backup' ? 'Conta de backup' : 'Servidor de arquivos' }}</strong>
                        <span>{{ $impact['device'] ? 'Equipamento: '.$impact['device'] : 'Sem equipamento vinculado' }}</span>
                    </div>
                    <div class="ftp-delete-summary__stats">
                        <div><strong>{{ $impact['receipts'] }}</strong><span>Recebimento(s)</span></div>
                        <div><strong>{{ $impact['purpose'] === 'file_server' ? $impact['stored_files'] : $impact['artifacts'] }}</strong><span>{{ $impact['purpose'] === 'file_server' ? 'Arquivo(s) no servidor' : 'Backup(s) processado(s)' }}</span></div>
                        <div><strong>{{ $formatSize((int) ($impact['purpose'] === 'file_server' ? $impact['stored_bytes'] : $impact['artifact_bytes'])) }}</strong><span>Dados armazenados</span></div>
                    </div>
                </section>

                <fieldset class="ftp-delete-modes" @if($errors->has('mode')) aria-describedby="ftp-delete-error" @endif>
                    <legend>O que deseja excluir?</legend>
                    <label class="ftp-delete-mode"><input type="radio" name="mode" value="account" required @checked($selectedDeletionMode === 'account')><span><strong>Somente a conta</strong><small>Revoga o acesso FTP. Arquivos e histórico permanecem.</small></span></label>
                    <label class="ftp-delete-mode"><input type="radio" name="mode" value="ftp_data" @checked($selectedDeletionMode === 'ftp_data')><span><strong>Conta e dados FTP</strong><small>Remove arquivos e recebimentos desta conta. Backups processados permanecem.</small></span></label>
                    <label class="ftp-delete-mode"><input type="radio" name="mode" value="all" @checked($selectedDeletionMode === 'all')><span><strong>Conta e todos os dados</strong><small>Também remove execuções, artefatos e arquivos finais vinculados. Ação irreversível.</small></span></label>
                </fieldset>

                <div class="ftp-delete-confirmation">
                    <label class="form-label" for="ftp-delete-confirmation">Digite a frase para confirmar</label>
                    <strong id="ftp-delete-phrase">{{ $confirmationPhrases[$selectedDeletionMode] ?? 'Selecione um modo de exclusão.' }}</strong>
                    <input class="form-control" id="ftp-delete-confirmation" name="confirmation" autocomplete="off" required @if($errors->has('confirmation')) aria-invalid="true" aria-describedby="ftp-delete-error" @endif>
                </div>

                <details class="ftp-delete-details">
                    <summary>Ver detalhes técnicos e caminhos</summary>
                    <dl class="ftp-detail-list">
                        <div><dt>Organização dos arquivos</dt><dd>{{ \App\Support\OperationalLabels::FTP_LAYOUTS[$impact['home_layout'] ?? 'legacy'] ?? $impact['home_layout'] }}</dd></div>
                        <div><dt>Diretório FTP</dt><dd><code>{{ $impact['chroot'] }}</code></dd></div>
                        <div><dt>PureDB</dt><dd>{{ $impact['puredb'] }}</dd></div>
                        <div><dt>Arquivos recebidos / em processamento / em quarentena</dt><dd>{{ $impact['incoming'] ?? 'Indisponível' }} / {{ $impact['processing'] ?? 'Indisponível' }} / {{ $impact['quarantine'] ?? 'Indisponível' }}</dd></div>
                        <div><dt>Tamanho recebido / em processamento / em quarentena</dt><dd>{{ isset($impact['physical']['incoming']['bytes']) ? $formatSize((int) $impact['physical']['incoming']['bytes']) : '—' }} / {{ isset($impact['physical']['processing']['bytes']) ? $formatSize((int) $impact['physical']['processing']['bytes']) : '—' }} / {{ isset($impact['physical']['quarantine']['bytes']) ? $formatSize((int) $impact['physical']['quarantine']['bytes']) : '—' }}</dd></div>
                        <div><dt>Diretório FTP existe</dt><dd>{{ !isset($impact['physical']['home_exists']) ? 'Indisponível' : ($impact['physical']['home_exists'] ? 'SIM' : 'Não') }}</dd></div>
                        <div><dt>Execuções / artefatos vinculados</dt><dd>{{ $impact['executions'] }} / {{ $impact['artifacts'] }}</dd></div>
                        <div><dt>Artefatos não atribuíveis com segurança</dt><dd>{{ $impact['unattributable_artifacts'] }}</dd></div>
                        <div><dt>Equipamento livre para nova conta</dt><dd>{{ $impact['device_released'] ? 'SIM' : 'Não se aplica' }}</dd></div>
                        @if($impact['unattributed_executions'])<div><dt>Execuções antigas sem vínculo seguro</dt><dd>{{ $impact['unattributed_executions'] }} — preservadas</dd></div>@endif
                    </dl>
                    @if($impact['stored_paths'])<div class="ftp-delete-details__paths"><strong>Caminhos do servidor de arquivos</strong><ul>@foreach($impact['stored_paths'] as $path)<li><code>{{ $path }}</code></li>@endforeach</ul></div>@endif
                </details>
            </div>
            <div class="modal__footer ftp-delete-modal__footer">
                <button type="button" class="btn btn--ghost" data-close-delete>Cancelar</button>
                <button type="submit" class="btn btn--danger" id="ftp-delete-submit" @if($impact['blocker'] || $impact['safety_error']) disabled @endif>Selecione o modo de exclusão</button>
            </div>
        </form>
    </div>
</dialog>
@endcan
@can('ftp.manage')
<dialog class="modal modal--sm" id="ftp-reveal-dialog" aria-labelledby="ftp-reveal-title"><div class="modal__surface"><div class="modal__header"><h2 class="modal__title" id="ftp-reveal-title">Acesso FTP atual</h2><button type="button" class="modal__close" data-close-reveal aria-label="Fechar"><x-icon name="close" size="sm" /></button></div><div class="modal__body ftp-modal-body"><dl class="ftp-detail-list"><div><dt>Usuário</dt><dd><code>{{ $ftpAccount->username }}</code></dd></div><div><dt>Senha</dt><dd><code id="ftp-reveal-secret">••••••••</code></dd></div></dl><p id="ftp-reveal-feedback" role="status" aria-live="polite"></p></div><div class="modal__footer ftp-modal-footer"><button type="button" class="btn btn--ghost" data-close-reveal>Fechar</button><button type="button" class="btn btn--primary" id="ftp-reveal-button">Mostrar senha</button></div></div></dialog>
<script>
(() => {
    const dialog = document.getElementById('ftp-reveal-dialog');
    const secret = document.getElementById('ftp-reveal-secret');
    const button = document.getElementById('ftp-reveal-button');
    const feedback = document.getElementById('ftp-reveal-feedback');
    let requestId = 0;
    const hide = () => { secret.textContent = '••••••••'; secret.dataset.visible = '0'; button.textContent = 'Mostrar senha'; feedback.textContent = ''; };
    document.getElementById('ftp-reveal-open').addEventListener('click', () => dialog.showModal());
    dialog.querySelectorAll('[data-close-reveal]').forEach(close => close.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => { requestId++; hide(); });
    button.addEventListener('click', async () => {
        if (secret.dataset.visible === '1') { hide(); return; }
        const currentRequest = ++requestId;
        button.disabled = true;
        feedback.textContent = 'Consultando senha...';
        try {
            const response = await fetch(@json(route('ftp.secret.reveal', $ftpAccount)), {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            });
            if (! response.ok) throw new Error('reveal failed');
            const data = await response.json();
            if (typeof data.secret !== 'string' || currentRequest !== requestId || ! dialog.open) return;
            secret.textContent = data.secret;
            secret.dataset.visible = '1';
            button.textContent = 'Ocultar senha';
            feedback.textContent = 'Senha atual exibida somente nesta janela.';
        } catch (_) {
            if (dialog.open) feedback.textContent = 'Não foi possível consultar a senha atual.';
        } finally {
            button.disabled = false;
        }
    });
})();
</script>
@php($hillstoneFtp = $ftpAccount->purpose === 'backup' && $ftpAccount->device?->platform === 'network' && mb_strtolower(trim($ftpAccount->device->vendor)) === 'hillstone')
<dialog class="modal modal--sm" id="ftp-rotate-dialog" aria-labelledby="ftp-rotate-title"><div class="modal__surface"><div class="modal__header"><h2 class="modal__title" id="ftp-rotate-title">Rotacionar senha FTP</h2><button type="button" class="modal__close" data-close-rotate aria-label="Fechar"><x-icon name="close" size="sm" /></button></div><form method="POST" action="{{ route('ftp.rotate', $ftpAccount) }}" id="ftp-rotate-form">@csrf<div class="modal__body ftp-modal-body"><div class="form-field"><label class="form-label" for="new_password">Nova senha</label><div style="display:flex;gap:.5rem"><input class="form-control" id="new_password" name="password" type="password" minlength="12" maxlength="40" autocomplete="new-password" required><button class="btn btn--secondary" type="button" data-generate-password>Gerar</button></div>@if($hillstoneFtp)<small>Hillstone: apenas letras e números. O botão Gerar cria uma senha compatível.</small>@endif</div><div class="form-field"><label class="form-label" for="new_password_confirmation">Confirmar senha</label><input class="form-control" id="new_password_confirmation" name="password_confirmation" type="password" minlength="12" maxlength="40" autocomplete="new-password" required></div></div><div class="modal__footer ftp-modal-footer"><button type="button" class="btn btn--ghost" data-close-rotate>Cancelar</button><button type="submit" class="btn btn--primary">Rotacionar senha</button></div></form></div></dialog>
<script>
(() => { const dialog = document.getElementById('ftp-rotate-dialog'); const form = document.getElementById('ftp-rotate-form'); const hillstone = @json($hillstoneFtp); document.getElementById('ftp-rotate-open').addEventListener('click', () => dialog.showModal()); dialog.querySelectorAll('[data-close-rotate]').forEach(button => button.addEventListener('click', () => dialog.close())); dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); }); form.querySelector('[data-generate-password]').addEventListener('click', () => { const pools = hillstone ? ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789'] : ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghjkmnpqrstuvwxyz', '23456789', '!@#$%^*-_=+']; const all = pools.join(''); const length = hillstone ? 24 : 16; const randomBytes = (count) => { const b = new Uint8Array(count); crypto.getRandomValues(b); return b; }; const chars = Array.from(randomBytes(length), (b) => all[b % all.length]); const picks = randomBytes(pools.length); pools.forEach((pool, i) => { chars[i] = pool[picks[i] % pool.length]; }); const shuffleBytes = randomBytes(length); for (let i = chars.length - 1; i > 0; i--) { const j = shuffleBytes[i] % (i + 1); [chars[i], chars[j]] = [chars[j], chars[i]]; } const value = chars.join(''); form.elements.password.value = value; form.elements.password_confirmation.value = value; }); @if ($errors->has('password') || $errors->has('password_confirmation')) dialog.showModal(); @endif })();
</script>
@endcan
@can('ftp.delete')
<script>
(() => {
    const dialog = document.getElementById('ftp-delete-dialog');
    const phrase = document.getElementById('ftp-delete-phrase');
    const confirmation = document.getElementById('ftp-delete-confirmation');
    const submit = document.getElementById('ftp-delete-submit');
    const phrases = @json($confirmationPhrases);
    const submitLabels = { account: 'Excluir somente a conta', ftp_data: 'Excluir conta e dados FTP', all: 'Apagar tudo da conta' };
    const syncPhrase = () => {
        const mode = dialog.querySelector('input[name="mode"]:checked')?.value;
        phrase.textContent = phrases[mode] ?? 'Selecione um modo de exclusão.';
        submit.textContent = submitLabels[mode] ?? 'Selecione o modo de exclusão';
    };
    document.getElementById('ftp-delete-open').addEventListener('click', () => { @if (!$deletionPreview) location.href = @json(route('ftp.show', ['ftpAccount' => $ftpAccount, 'deletion_preview' => 1])); return; @endif syncPhrase(); dialog.showModal(); });
    dialog.querySelectorAll('[data-close-delete]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    dialog.querySelectorAll('input[name="mode"]').forEach(input => input.addEventListener('change', () => { syncPhrase(); confirmation.value = ''; }));
    syncPhrase();
    @if ($deletionPreview && $impact['physical'] === null && !$impact['deletion_mode']) setTimeout(() => location.reload(), 18000); @endif
    @if ($deletionPreview && !$impact['deletion_mode']) syncPhrase(); dialog.showModal(); @endif
})();
</script>
@endcan
@endsection
