@extends('layouts.app')

@section('title', 'Relatório de equipamentos — Backup Manager')

@section('page-header')
<header class="page-header">
    <div class="page-header__content">
        <p class="report-devices-breadcrumb"><a href="{{ route('reports.index') }}">Relatórios</a> / Equipamentos</p>
        <h1 class="page-header__title">Relatório de equipamentos</h1>
        <p class="page-header__description">Acompanhe o último backup, as falhas e a situação de cada equipamento.</p>
    </div>
    @can('reports.export')
        <a class="btn btn--primary" href="{{ route('reports.devices.export', $filters) }}">Exportar CSV</a>
    @endcan
</header>
@endsection

@section('content')
<div class="stack report-detail-page report-devices-page">
    <section class="card report-devices-filters" aria-labelledby="report-devices-filters-title">
        <div class="card__header">
            <div>
                <h2 class="card__title" id="report-devices-filters-title">Filtros</h2>
                <p class="card__description">Refine os equipamentos exibidos abaixo.</p>
            </div>
        </div>
        <div class="card__body">
            <form method="GET" action="{{ route('reports.devices') }}" class="report-devices-filter-grid">
                <div class="form-field">
                    <label class="form-label" for="status">Saúde</label>
                    <select class="form-control" id="status" name="status">
                        <option value="">Todas</option>
                        @foreach(['healthy', 'warning', 'critical', 'unknown'] as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $status === 'unknown' ? 'Sem backup' : \App\Support\HealthStatus::from($status)->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label" for="policy">Política</label>
                    <select class="form-control" id="policy" name="policy">
                        <option value="">Todos</option>
                        <option value="with" @selected(($filters['policy'] ?? '') === 'with')>Com política</option>
                        <option value="without" @selected(($filters['policy'] ?? '') === 'without')>Sem política</option>
                    </select>
                </div>
                <div class="form-field">
                    <label class="form-label" for="freshness">Backup</label>
                    <select class="form-control" id="freshness" name="freshness">
                        <option value="">Todos</option>
                        <option value="never" @selected(($filters['freshness'] ?? '') === 'never')>Nunca fez backup</option>
                        <option value="delayed" @selected(($filters['freshness'] ?? '') === 'delayed')>Atrasado</option>
                    </select>
                </div>
                <div class="report-devices-filter-actions">
                    <button type="submit" class="btn btn--primary">Aplicar filtros</button>
                    @if(array_filter($filters))
                        <a class="btn btn--secondary" href="{{ route('reports.devices') }}">Limpar</a>
                    @endif
                </div>
            </form>
        </div>
    </section>

    <section class="card report-devices-list" aria-labelledby="report-devices-list-title">
        <div class="card__header">
            <div>
                <h2 class="card__title" id="report-devices-list-title">Equipamentos encontrados</h2>
                <p class="card__description">Situação dos equipamentos dentro dos filtros selecionados.</p>
            </div>
            <span class="badge badge--neutral">{{ number_format($devices->total(), 0, ',', '.') }}</span>
        </div>
        <div class="table-shell" role="region" aria-label="Equipamentos" tabindex="0">
            <table class="data-table">
                <thead><tr><th>Equipamento</th><th>Fabricante</th><th>Método</th><th>Política</th><th>Último backup</th><th>Última falha</th><th>Saúde</th><th>Falhas seguidas</th></tr></thead>
                <tbody>
                    @forelse($devices as $row)
                        <tr>
                            <td data-label="Equipamento">{{ $row['name'] }}</td>
                            <td data-label="Fabricante">{{ $row['vendor'] }}</td>
                            <td data-label="Método">{{ \App\Support\OperationalLabels::METHODS[$row['method'] ?? ''] ?? '—' }}</td>
                            <td data-label="Política">{{ $row['policy_name'] ?? '—' }}</td>
                            <td data-label="Último backup">{{ $row['last_backup_at'] ? app(\App\Services\InstanceTimezone::class)->format(\Carbon\CarbonImmutable::parse($row['last_backup_at'])) : 'Nunca' }}</td>
                            <td data-label="Última falha">{{ $row['last_failure_at'] ? app(\App\Services\InstanceTimezone::class)->format(\Carbon\CarbonImmutable::parse($row['last_failure_at'])) : '—' }}</td>
                            <td data-label="Saúde"><span class="badge badge--{{ \App\Support\HealthStatus::from($row['status'])->badgeVariant() }}">{{ $row['status'] === 'unknown' ? 'Sem backup' : \App\Support\HealthStatus::from($row['status'])->label() }}</span></td>
                            <td data-label="Falhas seguidas">{{ $row['consecutive_failures'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="empty-table">Nenhum equipamento encontrado para os filtros selecionados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $devices->links() }}
    </section>
</div>
@endsection
