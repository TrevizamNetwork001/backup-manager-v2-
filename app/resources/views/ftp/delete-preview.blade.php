@extends('layouts.app')

@section('title', 'Excluir conta FTP — Backup Manager')

@section('page-header')
<header class="page-header device-purge-header">
    <div class="page-header__content">
        <p class="device-purge-header__eyebrow">FTP <span aria-hidden="true">/</span> Exclusão</p>
        <h1 class="page-header__title">Excluir conta FTP</h1>
        <p class="page-header__description">Confira os dados vinculados antes de confirmar.</p>
    </div>
    <div class="page-header__actions">
        <a href="{{ route('ftp.show', $ftpAccount) }}" class="btn btn--secondary">Voltar à conta</a>
    </div>
</header>
@endsection

@section('content')
@php
    $selectedDeletionMode = old('mode');
    $blocked = (bool) ($impact['blocker'] || $impact['safety_error'] || $impact['deletion_mode']);
    $formatSize = static fn (int $bytes) => $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.').' MB'
        : ($bytes >= 1024 ? number_format($bytes / 1024, 1, ',', '.').' KB' : number_format($bytes, 0, ',', '.').' bytes');
@endphp
<div class="device-purge-page ftp-purge-page">
    <section class="device-purge-hero" aria-labelledby="ftp-purge-name">
        <div class="device-purge-hero__icon"><x-icon name="ftp" size="lg" /></div>
        <div class="device-purge-hero__content">
            <p class="device-purge-hero__eyebrow">Conta selecionada</p>
            <h2 id="ftp-purge-name">{{ $impact['account'] }}</h2>
            <div class="device-purge-hero__meta">
                <span>{{ $impact['purpose'] === 'backup' ? 'Backup' : 'Servidor de arquivos' }}</span>
                <span>{{ $impact['device'] ? 'Equipamento: '.$impact['device'] : 'Sem equipamento vinculado' }}</span>
                <span>{{ \App\Support\OperationalLabels::FTP_LAYOUTS[$impact['home_layout'] ?? 'legacy'] ?? $impact['home_layout'] }}</span>
            </div>
        </div>
        <span class="device-purge-hero__badge"><x-icon name="alert" size="sm" /> Exclusão permanente</span>
    </section>

    @if($impact['deletion_mode'])
        <div class="device-purge-notice" role="status">
            <x-icon name="clock" />
            <div><strong>Exclusão em andamento</strong><p>Aguardando a revogação segura da conta FTP.</p>@if($impact['deletion_error'])<p class="device-purge-notice__detail">{{ $impact['deletion_error'] }}</p>@endif</div>
        </div>
    @endif
    @if($impact['blocker'] || $impact['safety_error'])
        <div class="device-purge-notice" role="status">
            <x-icon name="alert" />
            <div>
                <strong>Verificação da conta FTP</strong>
                @if($impact['blocker'])<p>{{ $impact['blocker'] }}</p>@endif
                @if($impact['safety_error'])<p>{{ $impact['safety_error'] }}</p>@endif
                @if($impact['physical'] === null)<p class="device-purge-notice__detail">A inspeção foi solicitada. Esta página será atualizada em alguns segundos.</p>@endif
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('ftp.delete', $ftpAccount) }}" class="ftp-purge-form">
        @csrf
        @method('DELETE')
        <section class="device-purge-section" aria-labelledby="ftp-purge-impact-title">
            <div class="device-purge-section__heading">
                <div>
                    <p class="device-purge-section__eyebrow">Resumo do impacto</p>
                    <h2 id="ftp-purge-impact-title">Dados vinculados a {{ $impact['account'] }}</h2>
                </div>
                <span class="device-purge-section__hint">Escolha o alcance abaixo</span>
            </div>
            <div class="device-purge-stats">
                <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="ftp" />Recebimentos</span><strong>{{ number_format($impact['receipts'], 0, ',', '.') }}</strong><small>registros da conta</small></div>
                <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="file" />Arquivos FTP</span><strong>{{ number_format($impact['stored_files'], 0, ',', '.') }}</strong><small>{{ $formatSize((int) $impact['stored_bytes']) }} no servidor de arquivos</small></div>
                <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="execution" />Execuções</span><strong>{{ number_format($impact['executions'], 0, ',', '.') }}</strong><small>histórico de backups</small></div>
                <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="archive" />Backups</span><strong>{{ number_format($impact['artifacts'], 0, ',', '.') }}</strong><small>{{ $formatSize((int) $impact['artifact_bytes']) }} em arquivos finais</small></div>
                <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="alert" />Em trânsito</span><strong>{{ ($impact['incoming'] ?? 0) + ($impact['processing'] ?? 0) + ($impact['quarantine'] ?? 0) }}</strong><small>entrada, processamento ou quarentena</small></div>
            </div>
        </section>

        <section class="device-purge-section" aria-labelledby="ftp-purge-options-title">
            <div class="device-purge-section__heading">
                <div>
                    <p class="device-purge-section__eyebrow">Alcance da exclusão</p>
                    <h2 id="ftp-purge-options-title">O que deseja remover?</h2>
                </div>
            </div>
            <fieldset class="ftp-purge-options" @if($errors->has('mode')) aria-describedby="ftp-delete-error" @endif>
                <legend class="ftp-purge-options__legend">Escolha o modo de exclusão</legend>
                <label class="ftp-purge-option">
                    <input type="radio" name="mode" value="account" required @checked($selectedDeletionMode === 'account')>
                    <span><strong>Somente a conta</strong><small>Revoga o acesso FTP e libera o equipamento, quando houver. Arquivos e histórico permanecem.</small></span>
                </label>
                <label class="ftp-purge-option">
                    <input type="radio" name="mode" value="ftp_data" @checked($selectedDeletionMode === 'ftp_data')>
                    <span><strong>Conta e dados FTP</strong><small>Remove os arquivos e recebimentos FTP. Backups já processados permanecem.</small></span>
                </label>
                <label class="ftp-purge-option">
                    <input type="radio" name="mode" value="all" @checked($selectedDeletionMode === 'all')>
                    <span><strong>Conta e todos os dados</strong><small>Também remove execuções, artefatos e arquivos finais vinculados. Não pode ser desfeito.</small></span>
                </label>
            </fieldset>
        </section>

        <details class="ftp-purge-technical">
            <summary>Ver detalhes técnicos e caminhos</summary>
            <dl class="ftp-detail-list">
                <div><dt>Diretório FTP</dt><dd><code>{{ $impact['chroot'] }}</code></dd></div>
                <div><dt>PureDB</dt><dd>{{ $impact['puredb'] }}</dd></div>
                <div><dt>Recebidos / em processamento / em quarentena</dt><dd>{{ $impact['incoming'] ?? 'Indisponível' }} / {{ $impact['processing'] ?? 'Indisponível' }} / {{ $impact['quarantine'] ?? 'Indisponível' }}</dd></div>
                <div><dt>Diretório FTP existe</dt><dd>{{ !isset($impact['physical']['home_exists']) ? 'Indisponível' : ($impact['physical']['home_exists'] ? 'SIM' : 'Não') }}</dd></div>
                <div><dt>Artefatos não atribuíveis com segurança</dt><dd>{{ $impact['unattributable_artifacts'] }}</dd></div>
                @if($impact['unattributed_executions'])<div><dt>Execuções antigas sem vínculo seguro</dt><dd>{{ $impact['unattributed_executions'] }} — preservadas</dd></div>@endif
            </dl>
            @if($impact['stored_paths'])<div class="ftp-purge-technical__paths"><strong>Caminhos do servidor de arquivos</strong><ul>@foreach($impact['stored_paths'] as $path)<li><code>{{ $path }}</code></li>@endforeach</ul></div>@endif
        </details>

        <section class="device-purge-confirm" aria-labelledby="ftp-purge-confirm-title">
            <div class="device-purge-confirm__heading">
                <span class="device-purge-confirm__icon"><x-icon name="alert" /></span>
                <div>
                    <p class="device-purge-section__eyebrow">Última etapa</p>
                    <h2 id="ftp-purge-confirm-title">Confirmar exclusão</h2>
                    <p>Escolha uma opção acima. A frase de confirmação aparece de acordo com o alcance selecionado.</p>
                </div>
            </div>
            <div class="device-purge-confirm__form">
                <label for="ftp-delete-confirmation">Digite a frase abaixo para confirmar:</label>
                <code class="device-purge-confirm__phrase" id="ftp-delete-phrase" aria-live="polite">{{ $confirmationPhrases[$selectedDeletionMode] ?? 'Escolha uma opção acima' }}</code>
                <input id="ftp-delete-confirmation" name="confirmation" class="form-control" autocomplete="off" spellcheck="false" required @if(!$selectedDeletionMode) disabled @endif @if($errors->has('confirmation')) aria-invalid="true" aria-describedby="ftp-delete-error" @endif>
                <p class="device-purge-confirm__help">A frase deve ser idêntica, incluindo letras maiúsculas e espaços.</p>
                @if($errors->has('mode') || $errors->has('confirmation'))<div class="alert alert--danger" role="alert" id="ftp-delete-error">@foreach($errors->get('mode') as $error)<p>{{ $error }}</p>@endforeach @foreach($errors->get('confirmation') as $error)<p>{{ $error }}</p>@endforeach</div>@endif
                <div class="device-purge-confirm__actions">
                    <button type="submit" class="btn btn--danger" id="ftp-delete-submit" @if($blocked || !$selectedDeletionMode) disabled @endif>{{ $selectedDeletionMode ? 'Confirmar exclusão' : 'Escolha o que excluir' }}</button>
                    <a href="{{ route('ftp.show', $ftpAccount) }}" class="btn btn--ghost">Cancelar</a>
                </div>
            </div>
        </section>
    </form>
</div>
<script>
(() => {
    const phrase = document.getElementById('ftp-delete-phrase');
    const confirmation = document.getElementById('ftp-delete-confirmation');
    const submit = document.getElementById('ftp-delete-submit');
    const phrases = @json($confirmationPhrases);
    const blocked = @json($blocked);
    const submitLabels = { account: 'Excluir somente a conta', ftp_data: 'Excluir conta e dados FTP', all: 'Apagar tudo da conta' };
    const syncMode = () => {
        const mode = document.querySelector('input[name="mode"]:checked')?.value;
        phrase.textContent = phrases[mode] ?? 'Escolha uma opção acima';
        confirmation.disabled = !mode;
        submit.disabled = blocked || !mode;
        submit.textContent = submitLabels[mode] ?? 'Escolha o que excluir';
    };
    document.querySelectorAll('input[name="mode"]').forEach(input => input.addEventListener('change', () => {
        confirmation.value = '';
        syncMode();
    }));
    syncMode();
    @if($impact['physical'] === null && !$impact['deletion_mode']) setTimeout(() => location.reload(), 18000); @endif
})();
</script>
@endsection
