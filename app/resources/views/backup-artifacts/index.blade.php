@extends('layouts.app')

@section('title', 'Artefatos — Backup Manager')
@section('page-title', 'Artefatos')
@section('page-description', 'Visualize, filtre e baixe os arquivos de backup disponíveis.')

@section('page-header')
<header class="page-header artifact-page-header">
    <div class="page-header__content">
        <h1 class="page-header__title">Artefatos de backup</h1>
        <p class="page-header__description">Visualize, filtre e baixe os arquivos de backup disponíveis.</p>
    </div>
    <div class="page-header__actions">
        <nav class="artifact-breadcrumb" aria-label="Caminho"><a href="{{ route('dashboard') }}">Home</a><x-icon name="chevron-right" size="sm" /><span>Artefatos</span></nav>
        @can('reports.view')
            <a class="btn btn--secondary" href="{{ route('reports.artifacts', ['status' => 'deleted']) }}">Histórico de removidos</a>
        @endcan
    </div>
</header>
@endsection

@section('content')
@php
    $formatSize = static fn (int $bytes) => $bytes >= 1048576
        ? number_format($bytes / 1048576, 1, ',', '.').' MB'
        : ($bytes >= 1024 ? number_format($bytes / 1024, 1, ',', '.').' KB' : number_format($bytes, 0, ',', '.').' bytes');
@endphp
<div class="backup-artifacts-page artifact-index">

    <form method="GET" action="{{ route('backup-artifacts.index') }}" class="artifact-filter-bar" aria-label="Filtrar artefatos">
        <label class="artifact-filter artifact-filter--search"><span>Buscar</span><input class="form-control" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nome do arquivo, equipamento, IP, site..."></label>
        <label class="artifact-filter"><span>Período</span><select class="form-control" name="period"><option value="7" @selected(($filters['period'] ?? '30') === '7')>Últimos 7 dias</option><option value="30" @selected(($filters['period'] ?? '30') === '30')>Últimos 30 dias</option><option value="90" @selected(($filters['period'] ?? '30') === '90')>Últimos 90 dias</option><option value="all" @selected(($filters['period'] ?? '30') === 'all')>Todo o período</option></select></label>
        <label class="artifact-filter"><span>Site / POP</span><select class="form-control" name="site_id"><option value="">Todos</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected((string) ($filters['site_id'] ?? '') === (string) $site->id)>{{ $site->name }}</option>@endforeach</select></label>
        <label class="artifact-filter"><span>Fabricante</span><select class="form-control" name="vendor"><option value="">Todos</option>@foreach($vendors as $vendor)<option value="{{ $vendor }}" @selected(($filters['vendor'] ?? '') === $vendor)>{{ $vendor }}</option>@endforeach</select></label>
        <label class="artifact-filter"><span>Tipo</span><select class="form-control" name="type"><option value="">Todos</option>@foreach($types as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ $type }}</option>@endforeach</select></label>
        <div class="artifact-filter-actions"><button class="btn btn--primary" type="submit">Filtrar</button><a class="btn btn--secondary" href="{{ route('backup-artifacts.index') }}"><x-icon name="refresh" size="sm" /> Limpar</a></div>
    </form>

    <div class="artifact-workspace">
        <section class="artifact-list" aria-label="Lista de artefatos de backup">
            @if($artifacts->isEmpty())
                <div class="empty-state"><div class="empty-state__icon" aria-hidden="true"><x-icon name="file" /></div><h2 class="empty-state__title">Nenhum artefato disponível encontrado</h2><p class="empty-state__description">Altere os filtros ou aguarde a coleta de novos arquivos.</p></div>
            @else
                <div class="table-shell" role="region" aria-label="Tabela de artefatos" tabindex="0">
                    <table class="data-table artifact-table">
                        <thead><tr><th class="artifact-select-cell"><input type="checkbox" class="form-control artifact-select-checkbox" data-select-all aria-label="Selecionar todos os artefatos desta página"></th><th>Data/hora</th><th>Equipamento</th><th>Site / POP</th><th>Fabricante</th><th>Tipo</th><th>Arquivo</th><th>Tamanho</th><th>Status</th><th>Ações</th></tr></thead>
                        <tbody>
                            @foreach($artifacts as $artifact)
                                @php($zteZip = app(\App\Services\ZteBackupBundle::class)->isFtpOlt($artifact))
                                @php($zteBundle = $zteBundles->get($artifact->id))
                                <tr @class(['is-selected' => $selectedArtifact?->id === $artifact->id])>
                                    <td data-label="Selecionar" class="artifact-select-cell"><input type="checkbox" class="form-control artifact-select-checkbox" data-artifact-select value="{{ $artifact->id }}" @checked($selectedArtifact?->id === $artifact->id) aria-label="Selecionar artefato {{ $artifact->original_filename }}"></td>
                                    <td data-label="Data/hora" class="artifact-date">{{ app(\App\Services\InstanceTimezone::class)->format($artifact->created_at, 'd/m/Y H:i') }}</td>
                                    <td data-label="Equipamento"><strong>{{ $artifact->device?->name ?? 'Equipamento removido' }}</strong></td>
                                    <td data-label="Site / POP">{{ $artifact->device?->site?->name ?? '—' }}</td>
                                    <td data-label="Fabricante"><span class="vendor-cell"><span>{{ $artifact->device?->vendor ?? '—' }}</span></span></td>
                                    <td data-label="Tipo"><span class="artifact-type">{{ $artifact->type }}</span></td>
                                    <td data-label="Arquivo" class="artifact-filename" title="{{ $zteBundle ? implode(', ', $zteBundle['filenames']) : $artifact->original_filename }}">{{ $zteBundle ? 'Backup ZTE (3 arquivos)' : ($artifact->original_filename ?: 'Artefato #'.$artifact->id) }}</td>
                                    <td data-label="Tamanho">{{ $formatSize($zteBundle['size_bytes'] ?? $artifact->size_bytes) }}</td>
                                    <td data-label="Status"><span class="badge badge--{{ $artifact->isTemporaryFtpUpload() ? 'warning' : ($artifact->status === 'available' ? 'success' : ($artifact->status === 'missing' ? 'danger' : 'warning')) }}">{{ $artifact->statusLabel() }}</span></td>
                                    <td data-label="Ações">
                                        <div class="artifact-row-actions">
                                            @can('backup_artifacts.download')
                                                @if($artifact->status === 'available' && ! $artifact->isTemporaryFtpUpload())
                                                    <a href="{{ route('backup-artifacts.download', $artifact) }}" aria-label="{{ $zteZip ? 'Baixar ZIP de' : 'Baixar' }} {{ $artifact->original_filename }}" title="Baixar"><x-icon name="backup" size="sm" /><span>{{ $zteZip ? 'Baixar ZIP' : 'Baixar' }}</span></a>
                                                @endif
                                            @endcan
                                            <a href="{{ route('backup-artifacts.index', array_merge(request()->except('artifact', 'status'), ['artifact' => $artifact->id])) }}#artifact-details" aria-label="Selecionar detalhes de {{ $artifact->original_filename }}" title="Ver detalhes"><x-icon name="eye" size="sm" /><span>Ver</span></a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <details class="artifact-detail-panel" id="artifact-details" aria-label="Detalhes do artefato" @if($selectedArtifact) open @endif>
            <summary class="artifact-detail-panel__header"><h2>Detalhes do artefato</h2><x-icon name="chevron-down" size="sm" /></summary>
            @if($selectedArtifact)
                <div class="artifact-detail-panel__body">
                    <div class="artifact-detail-panel__identity"><strong>{{ $selectedArtifact->device?->name ?? 'Equipamento removido' }}</strong><span class="badge badge--{{ $selectedArtifact->isTemporaryFtpUpload() ? 'warning' : ($selectedArtifact->status === 'available' ? 'success' : ($selectedArtifact->status === 'missing' ? 'danger' : 'warning')) }}">{{ $selectedArtifact->statusLabel() }}</span></div>
                    @if($selectedArtifact->isTemporaryFtpUpload())<p class="muted-text">Arquivo temporário do FTP. A transferência final não foi confirmada; não use para restauração.</p>@endif
                    <p class="artifact-detail-panel__device"><span class="vendor-cell"><span>{{ $selectedArtifact->device?->vendor ?? 'Fabricante desconhecido' }}</span></span> · {{ $selectedArtifact->device?->model ?: ($selectedArtifact->device?->platform ?? $selectedArtifact->type) }}</p>
                    <dl class="artifact-detail-list">
                        <div><dt>Data e hora</dt><dd>{{ app(\App\Services\InstanceTimezone::class)->format($selectedArtifact->created_at, 'd/m/Y H:i:s') }}</dd></div>
                        <div><dt>Equipamento</dt><dd>{{ $selectedArtifact->device?->name ?? '—' }}</dd></div>
                        <div><dt>Site / POP</dt><dd>{{ $selectedArtifact->device?->site?->name ?? '—' }}</dd></div>
                        <div><dt>Arquivo</dt><dd>{{ $zteBundles->has($selectedArtifact->id) ? 'Backup ZTE (3 arquivos)' : ($selectedArtifact->original_filename ?: 'Artefato #'.$selectedArtifact->id) }}</dd></div>
                        @if($zteBundles->has($selectedArtifact->id))<div><dt>Arquivos no ZIP</dt><dd>{{ implode(', ', $zteBundles->get($selectedArtifact->id)['filenames']) }}</dd></div>@endif
                        <div><dt>Tamanho</dt><dd>{{ $formatSize($zteBundles->get($selectedArtifact->id)['size_bytes'] ?? $selectedArtifact->size_bytes) }}</dd></div>
                        <div><dt>{{ $zteBundles->has($selectedArtifact->id) ? 'SHA256 do patch.cfg' : 'SHA256' }}</dt><dd class="text-technical">{{ $selectedArtifact->sha256 }}</dd></div>
                        <div><dt>Política</dt><dd>{{ $selectedArtifact->backupPolicy?->name ?? '—' }}</dd></div>
                        <div><dt>Execução</dt><dd>#{{ $selectedArtifact->backup_execution_id }}</dd></div>
                        <div><dt>Tipo</dt><dd>{{ $selectedArtifact->type }}</dd></div>
                        <div><dt>Validação registrada</dt><dd>{{ app(\App\Services\InstanceTimezone::class)->format($selectedArtifact->validated_at, 'd/m/Y H:i') }}</dd></div>
                    </dl>
                    <div class="artifact-detail-actions">
                        @can('backup_artifacts.download')
                            @if($selectedArtifact->status === 'available' && ! $selectedArtifact->isTemporaryFtpUpload())
                                <a class="btn btn--primary" href="{{ route('backup-artifacts.download', $selectedArtifact) }}"><x-icon name="backup" size="sm" /> {{ app(\App\Services\ZteBackupBundle::class)->isFtpOlt($selectedArtifact) ? 'Baixar ZIP' : 'Baixar' }}</a>
                            @endif
                            @if($selectedArtifact->type === 'config' || ($selectedArtifact->type === 'binary' && $selectedArtifact->backupPolicy?->method === 'a10_system'))
                                <a class="btn btn--secondary" href="{{ route('backup-artifacts.versions', $selectedArtifact) }}">Ver versões</a>
                            @endif
                        @endcan
                        <a class="btn btn--secondary" href="{{ route('backup-artifacts.show', $selectedArtifact) }}"><x-icon name="eye" size="sm" /> Ver detalhes</a>
                    </div>
                </div>
            @endif
        </details>
    </div>
    <div class="artifact-list-footer">
        @if($artifacts->hasPages())
            <div class="pagination-container">{{ $artifacts->links() }}</div>
        @else
            <span>Mostrando {{ $artifacts->firstItem() ?? 0 }} a {{ $artifacts->lastItem() ?? 0 }} de {{ number_format($artifacts->total(), 0, ',', '.') }} artefatos</span>
        @endif
    </div>
</div>
<script>
    (() => {
        const selectAll = document.querySelector('[data-select-all]');
        const artifactCheckboxes = [...document.querySelectorAll('[data-artifact-select]')];
        const current = new URL(window.location.href);

        const updateDetailsSelection = (artifactId) => {
            if (artifactId) {
                current.searchParams.set('artifact', artifactId);
                current.hash = 'artifact-details';
            } else {
                current.searchParams.delete('artifact');
                current.hash = '';
            }
            window.location.assign(current.toString());
        };

        selectAll?.addEventListener('change', () => {
            artifactCheckboxes.forEach((checkbox) => {
                checkbox.checked = selectAll.checked;
            });
        });

        artifactCheckboxes.forEach((checkbox) => {
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) {
                    artifactCheckboxes.forEach((other) => {
                        if (other !== checkbox) {
                            other.checked = false;
                        }
                    });
                    updateDetailsSelection(checkbox.value);
                    return;
                }

                if (Number(current.searchParams.get('artifact')) === Number(checkbox.value)) {
                    updateDetailsSelection(null);
                }
            });
        });
    })();
</script>
@endsection
