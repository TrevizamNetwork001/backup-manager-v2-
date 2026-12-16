@extends('layouts.app')
@section('title', 'Dashboard — Backup Manager')
@section('page-title', 'Dashboard')
@section('page-description', 'Visão geral do ambiente de backup da infraestrutura.')
@section('content')
<div class="reference-dashboard">
    <div class="dashboard-date">{{ ucfirst($localNow->locale('pt_BR')->isoFormat('dddd, D [de] MMMM [de] YYYY')) }} <span>◷ {{ $localNow->format('H:i') }}</span></div>
    <div class="dashboard-kpis">
        @foreach ([
            ['Sites / POPs', $siteCount, 'Total cadastrados', 'sites.index', 'dashboard-sites', 'purple'],
            ['Equipamentos', $deviceCount, 'Total cadastrados', 'devices.index', 'dashboard-devices', 'sky'],
            ['Backups (24h)', $successCount, 'Execuções concluídas', 'backup-executions.index', 'dashboard-backups', 'green'],
            ['Falhas (24h)', $failureCount, 'Execuções com erro', 'backup-executions.index', 'dashboard-failures', 'red'],
            ['Artefatos', $artifactCount, 'Arquivos armazenados', 'backup-artifacts.index', 'dashboard-artifacts', 'amber']
        ] as [$label, $value, $detail, $route, $icon, $color])
            <a class="reference-stat" href="{{ route($route) }}"><span class="reference-stat__icon {{ $color }}"><x-icon :name="$icon" /></span><span><small>{{ $label }}</small><strong>{{ number_format($value, 0, ',', '.') }}</strong><em>{{ $detail }}</em></span></a>
        @endforeach
    </div>
    <div class="dashboard-overview">
        <section class="reference-panel chart-panel">
            <div class="chart-heading">
                <h2>Execuções de backup</h2>
                <details class="chart-filter-menu" @if ($errors->hasAny(['period', 'start_date', 'end_date'])) open @endif>
                    <summary>{{ $chartLabel }} <span aria-hidden="true">⌄</span></summary>
                    <form method="GET" action="{{ route('dashboard') }}" class="chart-filters">
                        <label>Período
                            <select name="period" aria-label="Período do gráfico">
                                <option value="7d" @selected(old('period', $period) === '7d')>Últimos 7 dias</option>
                                <option value="14d" @selected(old('period', $period) === '14d')>Últimos 14 dias</option>
                                <option value="30d" @selected(old('period', $period) === '30d')>Últimos 30 dias</option>
                                <option value="custom" @selected(old('period', $period) === 'custom')>Datas específicas</option>
                            </select>
                        </label>
                        <label>De <input type="date" name="start_date" value="{{ old('start_date', $chartStart->format('Y-m-d')) }}" onchange="this.form.elements.period.value='custom'"></label>
                        <label>Até <input type="date" name="end_date" value="{{ old('end_date', $chartEnd->format('Y-m-d')) }}" onchange="this.form.elements.period.value='custom'"></label>
                        <button type="submit">Aplicar</button>
                        @error('period') <p class="chart-filters__error">{{ $message }}</p> @enderror
                        @error('start_date') <p class="chart-filters__error">{{ $message }}</p> @enderror
                        @error('end_date') <p class="chart-filters__error">{{ $message }}</p> @enderror
                    </form>
                </details>
            </div>
            <div class="backup-chart-scroll"><div class="backup-chart" role="img" aria-label="Execuções de backup de {{ $chartStart->format('d/m/Y') }} até {{ $chartEnd->format('d/m/Y') }}" style="--chart-days: {{ $days->count() }}">
                @foreach ($days as $day)
                    @php $total = $day['success'] + $day['failure'] + $day['other']; @endphp
                    <div class="backup-chart__day" title="{{ $day['label'] }}: {{ $day['success'] }} concluídas, {{ $day['failure'] }} falhas, {{ $day['other'] }} outras">
                        <div class="backup-chart__track"><div class="backup-chart__bar" style="height: {{ $total ? max(4, $total / $chartMax * 100) : 0 }}%"><span class="is-success" style="flex: {{ $day['success'] }}"></span><span class="is-other" style="flex: {{ $day['other'] }}"></span><span class="is-failure" style="flex: {{ $day['failure'] }}"></span></div></div><span>{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div></div><div class="chart-legend"><span><i class="green-dot"></i>Concluído</span><span><i class="amber-dot"></i>Outros</span><span><i class="red-dot"></i>Erro</span></div>
        </section>
        <section class="reference-panel status-panel">
            <h2>Status dos equipamentos</h2>
            <div class="device-status">
                <div class="device-ring {{ $deviceCount === 0 ? 'is-empty' : '' }}" style="--healthy: {{ $ringHealthyPercent }}%; --failed-end: {{ $ringFailedEndPercent }}%">
                    <div class="device-ring__content"><strong>{{ $deviceCount }}</strong><span>equipamentos</span></div>
                </div>
                <div class="status-legend">
                    <div><i class="green-dot"></i><span>Ativos sem falha</span><strong>{{ $activeWithoutFailure }}</strong><small>{{ $activeWithoutFailurePercent }}%</small></div>
                    <div><i class="red-dot"></i><span>Falha no backup</span><strong>{{ $failedBackupDevices }}</strong><small>{{ $failedDevicePercent }}%</small></div>
                    <div><i class="slate-dot"></i><span>Inativos</span><strong>{{ $inactiveDevices }}</strong><small>{{ $inactiveDevicePercent }}%</small></div>
                </div>
            </div>
        </section>
        <section class="reference-panel ftp-summary">
            <div class="reference-panel__heading"><h2>Contas FTP</h2><a href="{{ route('ftp.index') }}">Ver todas →</a></div>
            <dl>
                <div><dt><span class="ftp-summary-icon ftp-summary-icon--blue"><x-icon name="database" /></span> Total de contas</dt><dd>{{ $ftpCount }}</dd></div>
                <div><dt><span class="ftp-summary-icon ftp-summary-icon--green"><x-icon name="check-circle" /></span> Ativas</dt><dd>{{ $activeFtpCount }}</dd></div>
                <div><dt><span class="ftp-summary-icon ftp-summary-icon--red"><x-icon name="error" /></span> Desativadas</dt><dd>{{ $inactiveFtpCount }}</dd></div>
                <div><dt><span class="ftp-summary-icon ftp-summary-icon--amber"><x-icon name="folder" /></span> Servidor de arquivos</dt><dd>{{ $fileServerCount }}</dd></div>
                <div><dt><span class="ftp-summary-icon ftp-summary-icon--sky"><x-icon name="server" /></span> Backup (equipamentos)</dt><dd>{{ $backupFtpCount }}</dd></div>
            </dl>
        </section>
    </div>
    <section class="reference-panel dashboard-overdue" aria-labelledby="dashboard-overdue-title">
        <div class="reference-panel__heading"><h2 id="dashboard-overdue-title">Backups em atraso ({{ $overdueBackupsCount }})</h2><a href="{{ route('backup-health.index') }}">Ver status dos backups →</a></div>
        @if($overdueBackups->isEmpty())
            <p class="dashboard-overdue__empty">Nenhum backup em atraso no momento.</p>
        @else
            <div class="table-shell" role="region" aria-label="Backups em atraso" tabindex="0"><table class="data-table">
                <thead><tr><th>Equipamento</th><th>Política</th><th>Último backup válido</th><th>Situação</th><th>Histórico</th></tr></thead>
                <tbody>
                    @foreach($overdueBackups as $device)
                        @php
                            $ftpDelayed = str_starts_with($device['reason'], 'ftp_');
                            $lastSuccess = $ftpDelayed ? $device['last_ftp_success_at'] : $device['last_success_at'];
                        @endphp
                        <tr>
                            <td data-label="Equipamento">{{ $device['name'] }}</td>
                            <td data-label="Política">{{ implode(' · ', $device['policy_names']) ?: '—' }}</td>
                            <td data-label="Último backup válido">{{ $lastSuccess ? $timezone->format($lastSuccess, 'd/m/Y H:i') : '—' }}</td>
                            <td data-label="Situação"><span class="badge badge--{{ $device['status'] === 'critical' ? 'danger' : 'warning' }}">{{ $device['status'] === 'critical' ? 'Muito atrasado' : 'Atrasado' }}</span></td>
                            <td data-label="Histórico"><a href="{{ route('backup-executions.index', ['device_id' => $device['device_id']]) }}">Ver execuções</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
    <div class="dashboard-bottom">
        <section class="reference-panel">
            <div class="reference-panel__heading"><h2>Últimas execuções</h2><a href="{{ route('backup-executions.index') }}">Ver todas →</a></div>
            <div class="table-shell"><table class="data-table">
                <thead><tr><th>Início</th><th>Equipamento</th><th>Tipo</th><th>Status</th><th>Duração</th></tr></thead>
                <tbody>
                @forelse ($recentExecutions as $execution)
                    @php
                        $durationSeconds = $execution->durationSeconds();
                    @endphp
                    <tr>
                        <td data-label="Início">{{ ($execution->started_at ?? $execution->created_at)?->setTimezone($instanceTimezone)->format('d/m/Y H:i') }}</td>
                        <td data-label="Equipamento">{{ $execution->device?->name ?? '—' }}</td>
                        <td data-label="Tipo">{{ $execution->origin === 'ftp_received' ? 'FTP' : 'Backup' }}</td>
                        <td data-label="Status"><span class="badge badge--{{ $execution->status === 'succeeded' ? 'success' : (in_array($execution->status, ['failed', 'timed_out']) ? 'danger' : 'neutral') }}">{{ \App\Support\OperationalLabels::EXECUTION_STATUSES[$execution->status] ?? $execution->status }}</span></td>
                        <td data-label="Duração" class="duration-cell">{{ $durationSeconds === null ? '—' : $durationSeconds.'s' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty-table">Nenhuma execução registrada.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
        <section class="reference-panel">
            <div class="reference-panel__heading"><h2>Recebimentos FTP recentes</h2><a href="{{ route('ftp.index') }}">Ver todas →</a></div>
            <div class="table-shell"><table class="data-table">
                <thead><tr><th>Data/Hora</th><th>Arquivo</th><th>Tamanho</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($recentReceipts as $receipt)
                    @php
                        $filename = $receipt->status === 'stored' && $receipt->platform === 'olt'
                            && mb_strtolower(trim((string) $receipt->vendor)) === 'fiberhome' && $receipt->relative_path
                                ? basename($receipt->relative_path) : $receipt->original_filename;
                        $extensionPosition = strrpos($filename, '.');
                        $hasExtension = $extensionPosition !== false && $extensionPosition > 0 && $extensionPosition < strlen($filename) - 1;
                        $filenameStem = $hasExtension ? substr($filename, 0, $extensionPosition) : $filename;
                        $filenameExtension = $hasExtension ? substr($filename, $extensionPosition) : '';
                        $bytes = $receipt->size_bytes;
                        $size = $bytes === null ? '—' : ($bytes < 1024
                            ? number_format($bytes, 0, ',', '.').' B'
                            : ($bytes < 1048576
                                ? number_format($bytes / 1024, 1, ',', '.').' KB'
                                : ($bytes < 1073741824
                                    ? number_format($bytes / 1048576, 1, ',', '.').' MB'
                                    : number_format($bytes / 1073741824, 1, ',', '.').' GB')));
                    @endphp
                    <tr>
                        <td data-label="Data/Hora">{{ \Illuminate\Support\Carbon::parse($receipt->received_at, 'UTC')->setTimezone($instanceTimezone)->format('d/m/Y H:i') }}</td>
                        <td data-label="Arquivo" class="filename-cell"><span class="filename-short" title="{{ $filename }}"><span class="filename-stem">{{ $filenameStem }}</span><span class="filename-extension">{{ $filenameExtension }}</span></span></td>
                        <td data-label="Tamanho" class="size-cell">{{ $size }}</td>
                        <td data-label="Status"><span class="badge badge--{{ $receipt->status === 'stored' ? 'success' : 'neutral' }}">{{ \App\Support\OperationalLabels::FTP_STATUSES[$receipt->status] ?? $receipt->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty-table">Nenhum arquivo recebido recentemente.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
    </div>
</div>
@endsection
