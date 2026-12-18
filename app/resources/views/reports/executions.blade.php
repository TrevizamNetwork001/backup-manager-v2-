@extends('layouts.app')

@section('title', 'Relatório de execuções — Backup Manager')

@section('page-header')
<header class="page-header">
    <div class="page-header__content">
        <p class="report-executions-breadcrumb"><a href="{{ route('reports.index') }}">Relatórios</a> / Execuções</p>
        <h1 class="page-header__title">Relatório de execuções</h1>
        <p class="page-header__description">Histórico e resultado dos backups · {{ $summary['period_label'] }}</p>
    </div>
    @can('reports.export')
        <a class="btn btn--primary" href="{{ route('reports.executions.export', $filters) }}">Exportar CSV</a>
    @endcan
</header>
@endsection

@section('content')
<div class="stack report-detail-page report-executions-page">
    <section class="card report-executions-filters" aria-labelledby="report-executions-filters-title">
        <div class="card__header">
            <div>
                <h2 class="card__title" id="report-executions-filters-title">Filtros</h2>
                <p class="card__description">Refine o histórico exibido abaixo.</p>
            </div>
        </div>
        <div class="card__body">
            <form method="GET" action="{{ route('reports.executions') }}" class="report-executions-filter-grid">
                <div class="form-field">
                    <label class="form-label" for="period">Período</label>
                    <select class="form-control" id="period" name="period">
                        <option value="">Todos</option>
                        @foreach(\App\Support\ReportPeriod::OPTIONS as $option)
                            <option value="{{ $option }}" @selected(($filters['period'] ?? '') === $option)>{{ \App\Support\ReportPeriod::label($option) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label" for="date_from">De</label>
                    <input class="form-control" type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
                </div>
                <div class="form-field">
                    <label class="form-label" for="date_to">Até</label>
                    <input class="form-control" type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
                </div>
                <div class="form-field">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-control" id="status" name="status">
                        <option value="">Todos</option>
                        @foreach(\App\Models\BackupExecution::STATUSES as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ \App\Support\OperationalLabels::EXECUTION_STATUSES[$status] ?? $status }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label" for="error_code">Código de erro</label>
                    <input class="form-control" type="text" id="error_code" name="error_code" value="{{ $filters['error_code'] ?? '' }}" placeholder="ex.: SSH_TIMEOUT">
                </div>
                <div class="report-executions-filter-actions">
                    <button type="submit" class="btn btn--primary">Aplicar filtros</button>
                    @if(array_filter($filters))
                        <a class="btn btn--secondary" href="{{ route('reports.executions') }}">Limpar</a>
                    @endif
                </div>
            </form>
        </div>
    </section>

    <section class="report-executions-metrics" aria-label="Resumo das execuções">
        <div class="card"><span>Total</span><strong>{{ number_format($summary['total'], 0, ',', '.') }}</strong></div>
        <div class="card"><span>Concluídos</span><strong>{{ number_format($summary['succeeded'], 0, ',', '.') }}</strong></div>
        <div class="card"><span>Falhas e expirados</span><strong>{{ number_format($summary['failed'] + $summary['timed_out'], 0, ',', '.') }}</strong></div>
        <div class="card"><span>Taxa de sucesso</span><strong>{{ $summary['success_rate_percent'] !== null ? $summary['success_rate_percent'].'%' : '—' }}</strong></div>
    </section>

    <section class="card report-executions-list" aria-labelledby="report-executions-list-title">
        <div class="card__header">
            <div>
                <h2 class="card__title" id="report-executions-list-title">Execuções encontradas</h2>
                <p class="card__description">Resultados dentro dos filtros selecionados.</p>
            </div>
            <span class="badge badge--neutral">{{ number_format($executions->total(), 0, ',', '.') }}</span>
        </div>
        <div class="table-shell" role="region" aria-label="Execuções" tabindex="0">
            <table class="data-table">
                <thead><tr><th>Data/Hora</th><th>Site</th><th>Equipamento</th><th>Política</th><th>Status</th><th>Tentativa</th><th>Tamanho</th><th>Erro</th></tr></thead>
                <tbody>
                    @forelse($executions as $execution)
                        <tr>
                            <td data-label="Data/Hora">{{ app(\App\Services\InstanceTimezone::class)->format($execution->created_at) }}</td>
                            <td data-label="Site">{{ $execution->device?->site?->name }}</td>
                            <td data-label="Equipamento">{{ $execution->device?->name }}</td>
                            <td data-label="Política">{{ $execution->backupPolicy?->name }}</td>
                            <td data-label="Status"><span class="badge badge--{{ in_array($execution->status, ['succeeded'], true) ? 'success' : (in_array($execution->status, ['failed', 'timed_out'], true) ? 'danger' : 'neutral') }}">{{ \App\Support\OperationalLabels::EXECUTION_STATUSES[$execution->status] ?? $execution->status }}</span></td>
                            <td data-label="Tentativa">{{ $execution->attempt }}</td>
                            <td data-label="Tamanho">{{ $execution->artifact?->size_bytes ? ($execution->artifact->size_bytes >= 1048576 ? number_format($execution->artifact->size_bytes / 1048576, 1, ',', '.').' MB' : number_format($execution->artifact->size_bytes / 1024, 1, ',', '.').' KB') : '—' }}</td>
                            <td data-label="Erro">{{ $execution->error_code }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty-table">Nenhuma execução encontrada para os filtros selecionados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $executions->links() }}
    </section>
</div>
@endsection
