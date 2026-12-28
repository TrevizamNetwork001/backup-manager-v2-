@extends('layouts.app')

@section('title', 'Excluir equipamento — Backup Manager')

@section('page-header')
<header class="page-header device-purge-header">
    <div class="page-header__content">
        <p class="device-purge-header__eyebrow">Equipamentos <span aria-hidden="true">/</span> Exclusão</p>
        <h1 class="page-header__title">Excluir equipamento</h1>
        <p class="page-header__description">Confira os dados vinculados antes de confirmar.</p>
    </div>
    <div class="page-header__actions">
        <a href="{{ route('devices.index') }}" class="btn btn--secondary">Voltar aos equipamentos</a>
    </div>
</header>
@endsection

@section('content')
<div class="device-purge-page">
    @if(session('warning'))
        <div class="alert alert--warning" role="status">{{ session('warning') }}</div>
    @endif

    <section class="device-purge-hero" aria-labelledby="device-purge-name">
        <div class="device-purge-hero__icon"><x-icon name="server" size="lg" /></div>
        <div class="device-purge-hero__content">
            <p class="device-purge-hero__eyebrow">Equipamento selecionado</p>
            <h2 id="device-purge-name">{{ $device->name }}</h2>
            <div class="device-purge-hero__meta">
                <span>{{ $device->vendor }}</span>
                <span class="mono">{{ $device->management_ip }}</span>
                @if($device->site)<span>{{ $device->site->name }}</span>@endif
            </div>
        </div>
        <span class="device-purge-hero__badge"><x-icon name="alert" size="sm" /> Exclusão permanente</span>
    </section>

    @if($impact['pending'])
        <div class="device-purge-notice device-purge-notice--pending" role="status">
            <x-icon name="clock" />
            <div>
                <strong>Exclusão em andamento</strong>
                <p>{{ $impact['ftp_account'] ? 'Aguardando a revogação segura da conta FTP.' : 'Aguardando a limpeza segura dos dados.' }}</p>
                @if($impact['pending']->error)<p class="device-purge-notice__detail">{{ $impact['pending']->error }}</p>@endif
            </div>
        </div>
    @endif

    @if($ftpPreview && !$impact['pending'] && ($ftpPreview['blocker'] || $ftpPreview['safety_error']))
        <div class="device-purge-notice device-purge-notice--pending" role="status">
            <x-icon name="alert" />
            <div>
                <strong>{{ $ftpPreview['physical'] === null ? 'Verificando a conta FTP' : 'Verificação da conta FTP' }}</strong>
                @if($ftpPreview['physical'] === null)
                    <p>Você já pode digitar a frase de confirmação. O botão de exclusão será liberado após a conferência dos arquivos FTP. Esta página será atualizada automaticamente.</p>
                @elseif($ftpPreview['blocker'])
                    <p>{{ $ftpPreview['blocker'] }}</p>
                @endif
                @if($ftpPreview['safety_error'])<p>{{ $ftpPreview['safety_error'] }}</p>@endif
            </div>
        </div>
    @endif

    <section class="device-purge-section" aria-labelledby="device-purge-impact-title">
        <div class="device-purge-section__heading">
            <div>
                <p class="device-purge-section__eyebrow">Resumo do impacto</p>
                <h2 id="device-purge-impact-title">Dados vinculados a {{ $device->name }}</h2>
            </div>
            <span class="device-purge-section__hint">Remoção definitiva</span>
        </div>
        <div class="device-purge-stats">
            <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="archive" />Backups</span><strong>{{ number_format($impact['artifacts'], 0, ',', '.') }}</strong><small>arquivos no histórico</small></div>
            <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="execution" />Execuções</span><strong>{{ number_format($impact['executions'], 0, ',', '.') }}</strong><small>registros de backup</small></div>
            <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="key" />Credenciais</span><strong>{{ number_format($impact['credentials'], 0, ',', '.') }}</strong><small>acessos cadastrados</small></div>
            <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="policy" />Políticas</span><strong>{{ number_format($impact['associations'], 0, ',', '.') }}</strong><small>associações</small></div>
            <div class="device-purge-stat"><span class="device-purge-stat__label"><x-icon name="ftp" />Conta FTP</span><strong>{{ $impact['ftp_account'] ? '1' : '0' }}</strong><small>{{ number_format($impact['ftp_receipts'], 0, ',', '.') }} recebimento(s)</small></div>
        </div>
    </section>

    <div class="device-purge-details">
        <section class="device-purge-detail device-purge-detail--removed" aria-labelledby="device-purge-removed-title">
            <div class="device-purge-detail__heading"><x-icon name="database" /><h2 id="device-purge-removed-title">O que será removido</h2></div>
            <ul>
                <li>Arquivos de backup e histórico de execuções deste equipamento</li>
                <li>Credenciais, associações e integração FTP vinculadas</li>
                <li>Conta FTP, recebimentos e seus arquivos, se existirem</li>
                <li>Registros de auditoria e notificações vinculados</li>
            </ul>
        </section>
        <section class="device-purge-detail" aria-labelledby="device-purge-preserved-title">
            <div class="device-purge-detail__heading"><x-icon name="shield" /><h2 id="device-purge-preserved-title">O que permanece</h2></div>
            <ul>
                <li>O Site / POP e as políticas que podem ser usadas por outros equipamentos</li>
                <li>Cópias externas, exceto as desta conta MEGA se você escolher apagá-las abaixo</li>
                <li>Scripts instalados no próprio equipamento; remova-os nele</li>
            </ul>
        </section>
    </div>

    @if(!$impact['pending'])
        <section class="device-purge-confirm" aria-labelledby="device-purge-confirm-title">
            <div class="device-purge-confirm__heading">
                <span class="device-purge-confirm__icon"><x-icon name="alert" /></span>
                <div>
                    <p class="device-purge-section__eyebrow">Última etapa</p>
                    <h2 id="device-purge-confirm-title">Confirmar exclusão</h2>
                    <p>Esta ação não pode ser desfeita. Depois de digitar a frase e clicar em Excluir, a remoção começa sem outra confirmação. Se houver conta FTP, a revogação e a limpeza continuam em segundo plano.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('devices.purge', $device) }}" class="device-purge-confirm__form">
                @csrf
                @if($impact['mega_copies'] > 0)
                    <label class="switch-row">
                        <input type="checkbox" name="delete_mega_copies" value="1" @checked(old('delete_mega_copies', false))>
                        <span><strong>Apagar também do MEGA</strong><small>{{ $impact['mega_copies'] }} cópia(s) verificada(s) deste equipamento na conta {{ $impact['mega_account'] }}. Desmarcado mantém essas cópias. Se marcado, a remoção no MEGA é permanente.</small></span>
                    </label>
                @endif
                @error('delete_mega_copies')<div class="alert alert--danger" role="alert">{{ $message }}</div>@enderror
                <label for="confirmation">Digite a frase abaixo para confirmar:</label>
                <code class="device-purge-confirm__phrase">EXCLUIR EQUIPAMENTO {{ $device->name }}</code>
                <input id="confirmation" name="confirmation" class="form-control" autocomplete="off" spellcheck="false" aria-describedby="device-purge-confirm-help" required>
                <p id="device-purge-confirm-help" class="device-purge-confirm__help">A frase deve ser idêntica, incluindo letras maiúsculas e espaços.</p>
                @error('confirmation')<div class="alert alert--danger" role="alert">{{ $message }}</div>@enderror
                @error('mode')<div class="alert alert--danger" role="alert">{{ $message }}</div>@enderror
                <div class="device-purge-confirm__actions">
                    <button type="submit" class="btn btn--danger" @if($ftpPreview && ($ftpPreview['blocker'] || $ftpPreview['safety_error'])) disabled @endif>{{ $ftpPreview && ($ftpPreview['blocker'] || $ftpPreview['safety_error']) ? 'Aguardando verificação FTP' : 'Excluir equipamento' }}</button>
                    <a href="{{ route('devices.index') }}" class="btn btn--ghost">Cancelar</a>
                </div>
            </form>
        </section>
    @endif
</div>
@if(!$impact['pending'])
<script>
(() => {
    const confirmation = document.getElementById('confirmation');
    const key = @json('device-purge-confirmation-'.$device->id);
    if (!confirmation) return;
    try {
        confirmation.value = sessionStorage.getItem(key) || '';
        confirmation.addEventListener('input', () => sessionStorage.setItem(key, confirmation.value));
        confirmation.form.addEventListener('submit', () => sessionStorage.removeItem(key));
    } catch (_) {}
})();
</script>
@endif
@if($ftpPreview && $ftpPreview['physical'] === null && !$impact['pending'])
<script>setTimeout(() => location.reload(), 5000);</script>
@endif
@endsection
