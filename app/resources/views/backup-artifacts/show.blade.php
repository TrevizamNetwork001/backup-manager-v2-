@extends('layouts.app')
@section('title', 'Artefato #'.$backupArtifact->id.' — Backup Manager')
@section('page-title', 'Artefato #'.$backupArtifact->id)
@section('page-description', 'Metadados do export validado.')
@section('page-header')
<header class="page-header artifact-detail-page-header">
    <div class="page-header__content">
        <h1 class="page-header__title">Detalhes do artefato</h1>
        <p class="page-header__description">Arquivo e integridade do backup #{{ $backupArtifact->id }}.</p>
    </div>
    <div class="page-header__actions">
        <a href="{{ route('backup-artifacts.index') }}" class="btn btn--secondary">Voltar aos artefatos</a>
    </div>
</header>
@endsection
@section('content')
<div class="backup-artifacts-page artifact-show-page stack">
@php
    $formatSize = static fn (int $bytes) => $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.').' MB'
        : ($bytes >= 1024 ? number_format($bytes / 1024, 1, ',', '.').' KB' : number_format($bytes, 0, ',', '.').' bytes');
    $formattedSize = $formatSize($backupArtifact->size_bytes);
    $statusVariant = $backupArtifact->status === 'available' && $backupArtifact->isTemporaryFtpUpload()
        ? 'warning'
        : ($backupArtifact->status === 'available' ? 'success' : ($backupArtifact->status === 'deleted' ? 'neutral' : 'warning'));
    $isA10Archive = $backupArtifact->type === 'binary' && $backupArtifact->backupPolicy?->method === 'a10_system';
    $hasVersions = $backupArtifact->type === 'config' || $isA10Archive;
    $canDownloadArtifact = $backupArtifact->status === 'available' && ! $backupArtifact->isTemporaryFtpUpload();
@endphp
@if(session('success'))
    <div class="alert alert--success" role="status">{{ session('success') }}</div>
@endif
<section class="artifact-show-hero">
    <span class="artifact-show-hero__icon"><x-icon name="file" size="lg" /></span>
    <div class="artifact-show-hero__main">
        <p>Arquivo #{{ $backupArtifact->id }}</p>
        <h2>{{ $backupArtifact->original_filename ?: 'Arquivo de backup' }}</h2>
        <span>{{ $backupArtifact->device->name }} @if($backupArtifact->device->site)· {{ $backupArtifact->device->site->name }}@endif</span>
    </div>
    <span class="badge badge--{{ $statusVariant }}">{{ $backupArtifact->statusLabel() }}</span>
</section>
@if($backupArtifact->isTemporaryFtpUpload() && $backupArtifact->status === 'available')
    <div class="alert alert--warning" role="alert">Este arquivo foi capturado com o nome temporário do Pure-FTPd. A transferência final não foi confirmada; não use este artefato para restauração.</div>
@endif
@can('backup_artifacts.download')
    @if($canDownloadArtifact || $hasVersions)
        <nav class="artifact-show-actions" aria-label="Ações do arquivo">
            @if($canDownloadArtifact)
                <a href="{{ route('backup-artifacts.download', $backupArtifact) }}" class="btn btn--primary">{{ app(\App\Services\ZteBackupBundle::class)->isFtpOlt($backupArtifact) ? 'Baixar ZIP' : 'Baixar arquivo' }}</a>
            @endif
            @if($hasVersions)
                <a href="{{ route('backup-artifacts.versions', $backupArtifact) }}" class="btn btn--secondary">Histórico e comparação</a>
            @endif
            @if($isA10Archive && $backupArtifact->status === 'available')
                <a href="{{ route('backup-artifacts.a10-configuration', [$backupArtifact, 'slot' => 'pri']) }}" class="btn btn--secondary">Configuração A10 deste backup</a>
            @endif
        </nav>
    @endif
@endcan

<div class="artifact-show-sections">
    <section class="card artifact-show-section" aria-labelledby="artifact-origin-title">
        <div class="card__header"><h2 class="card__title" id="artifact-origin-title">Origem do backup</h2></div>
        <div class="card__body">
            <dl class="artifact-show-fields">
                <div><dt>Equipamento</dt><dd>{{ $backupArtifact->device->name }}</dd></div>
                <div><dt>Fabricante / modelo</dt><dd><x-vendor-badge :vendor="$backupArtifact->device?->vendor" />{{ $backupArtifact->device?->model ? ' · '.$backupArtifact->device->model : '' }}</dd></div>
                <div><dt>Site / POP</dt><dd>{{ $backupArtifact->device->site?->name ?? '—' }}</dd></div>
                <div><dt>Política</dt><dd>{{ $backupArtifact->backupPolicy->name }}</dd></div>
                <div><dt>Execução</dt><dd><a class="link" href="{{ route('backup-executions.show', $backupArtifact->backup_execution_id) }}">Execução #{{ $backupArtifact->backup_execution_id }}</a></dd></div>
            </dl>
        </div>
    </section>
    <section class="card artifact-show-section" aria-labelledby="artifact-file-title">
        <div class="card__header"><h2 class="card__title" id="artifact-file-title">Arquivo</h2></div>
        <div class="card__body">
            <dl class="artifact-show-fields">
                <div><dt>Nome</dt><dd>{{ $backupArtifact->original_filename ?: 'Artefato #'.$backupArtifact->id }}</dd></div>
                <div><dt>Tipo</dt><dd>{{ ['config' => 'Configuração', 'binary' => 'Binário'][$backupArtifact->type] ?? $backupArtifact->type }}</dd></div>
                <div><dt>Tamanho</dt><dd>{{ $formattedSize }}</dd></div>
                <div><dt>Armazenamento</dt><dd>{{ $backupArtifact->storage === 'local' ? 'Local' : $backupArtifact->storage }}</dd></div>
                <div><dt>Validado em</dt><dd>{{ app(\App\Services\InstanceTimezone::class)->format($backupArtifact->validated_at) }}</dd></div>
            </dl>
        </div>
    </section>
</div>
<section class="card artifact-show-section artifact-show-integrity" aria-labelledby="artifact-integrity-title">
    <div class="card__header"><h2 class="card__title" id="artifact-integrity-title">Integridade e localização</h2></div>
    <div class="card__body">
        <dl class="artifact-show-fields">
            <div><dt>SHA256</dt><dd class="text-technical">{{ $backupArtifact->sha256 }}</dd></div>
            <div><dt>Caminho no armazenamento</dt><dd class="text-technical">{{ $backupArtifact->relative_path }}</dd></div>
            @if($backupArtifact->deleted_at)<div><dt>Removido em</dt><dd>{{ app(\App\Services\InstanceTimezone::class)->format($backupArtifact->deleted_at) }} · {{ $backupArtifact->deletionReasonLabel() }}</dd></div>@endif
            @if($backupArtifact->missing_at)<div><dt>Ausência detectada em</dt><dd>{{ app(\App\Services\InstanceTimezone::class)->format($backupArtifact->missing_at) }}</dd></div>@endif
        </dl>
    </div>
</section>

    @can('backup_artifacts.delete')
    <x-risk-zone description="Essa ação remove o arquivo físico do storage. A execução de backup permanecerá no histórico.">
        <div>
            <strong>Excluir artefato</strong>
            <p class="muted-text">{{ $backupArtifact->status === 'deleted' ? 'Este artefato já foi excluído.' : 'Requer confirmação com o nome do arquivo.' }}</p>
        </div>
        <button type="button" class="btn btn--secondary" id="artifact-delete-open" @disabled($preview->hasBlockers())>Excluir artefato</button>
    </x-risk-zone>

    <dialog class="modal" id="artifact-delete-dialog" aria-labelledby="artifact-delete-title">
        <div class="modal__surface">
            <div class="modal__header">
                <h2 class="modal__title" id="artifact-delete-title">Excluir artefato #{{ $backupArtifact->id }}</h2>
                <button type="button" class="modal__close" data-close-artifact-delete aria-label="Fechar"><x-icon name="close" size="sm" /></button>
            </div>
            <form method="POST" action="{{ route('backup-artifacts.destroy', $backupArtifact) }}">
                @csrf
                @method('DELETE')
                <div class="modal__body ftp-modal-body">
                    @if($errors->has('confirmation'))
                        <div class="alert alert--warning" role="alert">{{ $errors->first('confirmation') }}</div>
                    @endif

                    <dl class="risk-zone-preview">
                        <div><dt>Arquivo</dt> <dd>{{ $preview->resourceLabel }}</dd></div>
                        <div><dt>Equipamento</dt> <dd>{{ $backupArtifact->device->name }}</dd></div>
                        <div><dt>Execução</dt> <dd>#{{ $backupArtifact->backup_execution_id }} ({{ \App\Support\OperationalLabels::EXECUTION_STATUSES[$backupArtifact->backupExecution?->status ?? ''] ?? 'Desconhecido' }})</dd></div>
                        <div><dt>Tamanho</dt> <dd>{{ $formatSize((int) ($preview->filesBytes ?? 0)) }}</dd></div>
                        <div><dt>Arquivo físico</dt> <dd>{{ $preview->filesCount > 0 ? 'Existe' : 'Ausente' }}</dd></div>
                        @foreach($preview->preserved as $item)
                            <div><dt>Preservado</dt> <dd>{{ $item }}</dd></div>
                        @endforeach
                        @foreach($preview->warnings as $warning)
                            <div><dt>Aviso</dt> <dd class="warning">{{ $warning }}</dd></div>
                        @endforeach
                        @foreach($preview->blockers as $blocker)
                            <div><dt>Bloqueio</dt> <dd class="blocker">{{ $blocker }}</dd></div>
                        @endforeach
                    </dl>

                    <div class="form-field">
                        <label class="form-label" for="artifact-delete-confirmation">
                            Frase de confirmação: <strong id="artifact-delete-phrase">{{ $confirmationPhrase }}</strong>
                        </label>
                        <input class="form-control" id="artifact-delete-confirmation" name="confirmation" autocomplete="off" required
                            @if($errors->has('confirmation')) aria-invalid="true" @endif>
                    </div>
                </div>
                <div class="modal__footer ftp-modal-footer">
                    <button type="button" class="btn btn--ghost" data-close-artifact-delete>Cancelar</button>
                    <button type="submit" class="btn btn--danger" @disabled($preview->hasBlockers())>Excluir definitivamente</button>
                </div>
            </form>
        </div>
    </dialog>
    <script>
    (() => {
        const dialog = document.getElementById('artifact-delete-dialog');
        document.getElementById('artifact-delete-open')?.addEventListener('click', () => dialog.showModal());
        dialog.querySelectorAll('[data-close-artifact-delete]').forEach(btn => btn.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
        @if ($errors->has('confirmation')) dialog.showModal(); @endif
    })();
    </script>
    @endcan
</div>
@endsection
