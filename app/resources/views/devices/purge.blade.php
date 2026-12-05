@extends('layouts.app')

@section('title', 'Excluir equipamento — Backup Manager')
@section('page-title', 'Excluir equipamento')
@section('page-description', 'Revise o impacto antes de apagar os dados vinculados.')

@section('content')
<div class="modern-form-page stack">
    <article class="card">
        <div class="card__header"><div><h2 class="card__title">{{ $device->name }}</h2><p class="card__description">{{ $device->vendor }} · {{ $device->management_ip }}</p></div></div>
        <div class="card__body stack">
            @if(session('warning'))<div class="alert alert--warning">{{ session('warning') }}</div>@endif
            <div class="alert alert--warning">Esta exclusão é permanente. Backups e arquivos locais, execuções, credenciais, associações de políticas, integração e conta FTP, recebimentos e auditorias vinculadas serão removidos. Políticas compartilhadas e o Site / POP permanecem. Scripts instalados no próprio equipamento devem ser removidos nele.</div>
            @if($impact['pending'])
                <div class="alert alert--warning">Exclusão em andamento. {{ $impact['ftp_account'] ? 'Aguardando revogação da conta FTP.' : 'Aguardando limpeza segura dos dados.' }} {{ $impact['pending']->error }}</div>
            @endif
            @if($ftpPreview && $ftpPreview['blocker'] && !$impact['pending'])
                <div class="alert alert--warning">Conta FTP: {{ $ftpPreview['blocker'] }} @if($ftpPreview['physical'] === null) A inspeção foi solicitada; atualize a página em alguns segundos. @endif</div>
            @endif
            @if($ftpPreview && $ftpPreview['safety_error'] && !$impact['pending'])
                <div class="alert alert--warning">Conta FTP: {{ $ftpPreview['safety_error'] }}</div>
            @endif
            <ul>
                <li>{{ $impact['credentials'] }} credencial(is)</li>
                <li>{{ $impact['associations'] }} associação(ões) de política</li>
                <li>{{ $impact['executions'] }} execução(ões) de backup</li>
                <li>{{ $impact['artifacts'] }} arquivo(s) de backup</li>
                <li>{{ $impact['ftp_account'] ? '1 conta FTP' : 'Nenhuma conta FTP' }} e {{ $impact['ftp_receipts'] }} recebimento(s)</li>
            </ul>
            @if(!$impact['pending'])
                <form method="POST" action="{{ route('devices.purge', $device) }}" class="stack">
                    @csrf
                    <label for="confirmation">Digite <strong>EXCLUIR EQUIPAMENTO {{ $device->name }}</strong> para confirmar</label>
                    <input id="confirmation" name="confirmation" class="form-control" autocomplete="off" required>
                    @error('confirmation')<div class="alert alert--danger">{{ $message }}</div>@enderror
                    @error('mode')<div class="alert alert--danger">{{ $message }}</div>@enderror
                    <button type="submit" class="btn btn--danger">Excluir equipamento e dados vinculados</button>
                </form>
            @endif
            <a href="{{ route('devices.index') }}" class="btn btn--ghost">Voltar</a>
        </div>
    </article>
</div>
@endsection
