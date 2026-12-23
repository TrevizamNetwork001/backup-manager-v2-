@extends('layouts.app')
@section('title', 'Versões de configuração — Backup Manager')

@section('page-header')
<header class="page-header">
    <div class="page-header__content">
        <h1 class="page-header__title">Histórico de configurações</h1>
        <p class="page-header__description">{{ $backupArtifact->device?->name ?? 'Equipamento' }} · acompanhe as versões e veja o que mudou.</p>
    </div>
    <div class="page-header__actions"><a class="btn btn--secondary" href="{{ route('backup-artifacts.show', $backupArtifact) }}">Voltar ao arquivo</a></div>
</header>
@endsection

@section('content')
<div class="config-versions-page stack">
    <section class="config-versions-overview" aria-label="Resumo do histórico">
        <div class="config-versions-overview__identity">
            <span class="config-versions-overview__icon" aria-hidden="true"><x-icon name="file" size="lg" /></span>
            <div>
                <p class="config-versions-eyebrow">Histórico do equipamento</p>
                <h2>{{ $backupArtifact->device?->name ?? 'Equipamento' }}</h2>
                <p>Backups da mesma política, disponíveis para comparação.</p>
            </div>
        </div>
        <dl class="config-versions-stats">
            <div><dt>Backups</dt><dd>{{ $versions->count() }}</dd></div>
            <div><dt>Mais recente</dt><dd>{{ app(\App\Services\InstanceTimezone::class)->format($versions->first()['last_at'], 'd/m/Y H:i') }}</dd></div>
        </dl>
    </section>

    <p class="config-versions-explanation"><x-icon name="clock" size="sm" /> Cada backup aparece separadamente. Selecione um para compará-lo com o anterior. Os arquivos originais continuam disponíveis em Artefatos.@if($backupArtifact->type === 'binary') No A10, a comparação usa o startup-config.pri do pacote.@endif</p>

    <div class="config-versions-workspace">
        <section class="card config-versions-history" aria-labelledby="config-versions-history-title">
            <div class="card__header">
                <div><p class="config-versions-eyebrow">Versões disponíveis</p><h2 class="card__title" id="config-versions-history-title">Escolha uma versão</h2></div>
                <span class="badge badge--neutral">{{ $versions->count() }}</span>
            </div>
            <ol class="config-versions-list">
                @foreach($versions as $version)
                    @php($isSelected = $version['artifact']->id === $selected['artifact']->id)
                    <li>
                        <a class="config-versions-item {{ $isSelected ? 'is-selected' : '' }}" href="{{ route('backup-artifacts.versions', [$backupArtifact, 'version' => $version['artifact']->id]) }}" @if($isSelected) aria-current="page" @endif>
                            <span class="config-versions-item__number">{{ str_pad((string) ($versions->count() - $loop->index), 2, '0', STR_PAD_LEFT) }}</span>
                            <span class="config-versions-item__content">
                                <strong>{{ app(\App\Services\InstanceTimezone::class)->format($version['last_at'], 'd/m/Y H:i') }}</strong>
                                <small>Arquivo #{{ $version['artifact']->id }}</small>
                            </span>
                            <span class="config-versions-item__status">{{ $isSelected ? 'Selecionada' : 'Ver versão' }}</span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="card config-versions-comparison" aria-labelledby="config-versions-comparison-title">
            <div class="card__header config-versions-comparison__header">
                <div><p class="config-versions-eyebrow">Análise da versão</p><h2 class="card__title" id="config-versions-comparison-title">O que mudou?</h2></div>
                <a class="btn btn--secondary" href="{{ route('backup-artifacts.show', $selected['artifact']) }}">Ver arquivo #{{ $selected['artifact']->id }}</a>
            </div>
            <div class="card__body config-versions-comparison__body">
                @if($comparisonTexts === null)<div class="config-versions-comparison__range">
                    <div><span>Versão selecionada</span><strong>{{ app(\App\Services\InstanceTimezone::class)->format($selected['last_at'], 'd/m/Y H:i') }}</strong></div>
                    <x-icon name="arrow-right" size="sm" />
                    <div><span>Versão anterior</span><strong>{{ $previous ? app(\App\Services\InstanceTimezone::class)->format($previous['last_at'], 'd/m/Y H:i') : 'Ainda não existe' }}</strong></div>
                </div>@endif

                @if($comparisonTexts !== null && $comparisonTexts['previous'] !== null && $comparisonTexts['selected'] !== null)
                    <div class="config-versions-panes" aria-label="Configurações de duas datas lado a lado">
                        <section class="config-versions-pane" aria-label="Configuração anterior">
                            <header><span>Data anterior</span><strong>{{ app(\App\Services\InstanceTimezone::class)->format($previous['last_at'], 'd/m/Y H:i') }}</strong><small>Arquivo #{{ $previous['artifact']->id }}</small></header>
                            <pre class="config-versions-pane__content text-technical">{{ $comparisonTexts['previous'] }}</pre>
                        </section>
                        <section class="config-versions-pane" aria-label="Configuração selecionada">
                            <header><span>Data selecionada</span><strong>{{ app(\App\Services\InstanceTimezone::class)->format($selected['last_at'], 'd/m/Y H:i') }}</strong><small>Arquivo #{{ $selected['artifact']->id }}</small></header>
                            <pre class="config-versions-pane__content text-technical">{{ $comparisonTexts['selected'] }}</pre>
                        </section>
                    </div>
                    <section class="config-versions-changes" aria-label="Diferenças entre os backups">
                        <h3>Diferenças entre as datas</h3>
                @endif

                @if($isDatabaseFile)
                    <div class="config-versions-result config-versions-result--neutral"><x-icon name="file" /><div><strong>Arquivo de dados da OLT</strong><p>Este backup .dat é binário e não permite comparar linhas de configuração.@if($textArtifact) Para ver as mudanças, abra o histórico do arquivo de configuração em texto.@endif</p>@if($textArtifact)<a class="btn btn--secondary" href="{{ route('backup-artifacts.versions', $textArtifact) }}">Comparar configurações em texto</a>@endif</div></div>
                @elseif(!$previous)
                    <div class="config-versions-empty">
                        <span class="config-versions-empty__icon" aria-hidden="true"><x-icon name="file" size="lg" /></span>
                        <h3>Primeira versão disponível</h3>
                        <p>Uma comparação aparecerá quando houver outra versão deste equipamento e desta política.</p>
                    </div>
                @elseif($difference === null)
                    <div class="config-versions-result config-versions-result--neutral"><x-icon name="file" /><div><strong>Comparação de texto indisponível</strong><p>Um dos arquivos não contém texto comparável. Os backups continuam disponíveis para download.</p></div></div>
                @elseif(!$difference['changed'])
                    <div class="config-versions-result config-versions-result--success"><x-icon name="check-circle" /><div><strong>{{ ($difference['ignored_capture_timestamp'] ?? false) ? 'Sem alterações na configuração' : 'Sem alterações entre os backups' }}</strong><p>{{ ($difference['ignored_capture_timestamp'] ?? false) ? 'O RouterOS registrou horários de exportação diferentes no cabeçalho; as linhas de configuração são iguais.' : 'O conteúdo da configuração é igual ao da versão anterior.' }}</p></div></div>
                @else
                    <div class="config-versions-result config-versions-result--info"><x-icon name="file" /><div><strong>Alterações encontradas</strong><p>Linhas com − foram removidas; linhas com + foram adicionadas.</p></div></div>
                    <div class="config-versions-diff text-technical" role="region" aria-label="Linhas alteradas entre os backups" tabindex="0">
                        @foreach(explode("\n", rtrim($difference['text'], "\n")) as $line)
                            @php($lineType = str_starts_with($line, '@@') || str_starts_with($line, '--- ') || str_starts_with($line, '+++ ') || str_starts_with($line, '\\') ? 'meta' : (str_starts_with($line, '+') ? 'added' : (str_starts_with($line, '-') ? 'removed' : 'context')))
                            <div class="config-versions-diff__line config-versions-diff__line--{{ $lineType }}">{{ $line }}</div>
                        @endforeach
                    </div>
                    @if($difference['truncated'] ?? false)<p class="config-versions-truncated">Comparação longa: exibidos os primeiros 200 KB.</p>@endif
                @endif
                @if($comparisonTexts !== null && $comparisonTexts['previous'] !== null && $comparisonTexts['selected'] !== null)</section>@endif
            </div>
        </section>
    </div>
</div>
<script>
(() => {
    const list = document.querySelector('.config-versions-list');
    const selected = list?.querySelector('.config-versions-item.is-selected');
    if (!selected) return;
    list.scrollTop += selected.getBoundingClientRect().top - list.getBoundingClientRect().top - 12;
})();
</script>
@endsection
