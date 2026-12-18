@extends('layouts.app')
@section('title', 'Configuração A10 — Backup Manager')

@section('page-header')
<header class="page-header">
    <div class="page-header__content">
        <h1 class="page-header__title">Configuração A10</h1>
        <p class="page-header__description">{{ $backupArtifact->device?->name ?? 'Equipamento' }} · artefato #{{ $backupArtifact->id }}</p>
    </div>
    <div class="page-header__actions">
        <a class="btn btn--secondary" href="{{ route('backup-artifacts.show', $backupArtifact) }}">Voltar ao artefato</a>
    </div>
</header>
@endsection

@section('content')
<div class="a10-config-page stack">
    <section class="card a10-config-card" aria-labelledby="a10-config-title">
        <div class="card__header">
            <div>
                <h2 class="card__title" id="a10-config-title">Configuração salva</h2>
                <p class="card__description">Arquivo extraído de backup_system.tar. Mudanças não salvas no equipamento podem não constar aqui.</p>
            </div>
        </div>
        <nav class="a10-config-tabs" aria-label="Cópia da configuração">
            <a href="{{ route('backup-artifacts.a10-configuration', [$backupArtifact, 'slot' => 'pri']) }}" class="{{ $slot === 'pri' ? 'is-active' : '' }}" @if($slot === 'pri') aria-current="page" @endif>Principal <code>startup-config.pri</code></a>
            <a href="{{ route('backup-artifacts.a10-configuration', [$backupArtifact, 'slot' => 'sec']) }}" class="{{ $slot === 'sec' ? 'is-active' : '' }}" @if($slot === 'sec') aria-current="page" @endif>Secundária <code>startup-config.sec</code></a>
        </nav>
        <div class="a10-config-viewer">
            <div class="a10-config-viewer__header"><span>startup-config.{{ $slot }}</span><span>Somente leitura</span></div>
            <pre class="text-technical">{{ $content }}</pre>
        </div>
    </section>
</div>
@endsection
