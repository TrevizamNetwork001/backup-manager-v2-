@extends('layouts.app')

@section('title', 'Notificações — Backup Manager')
@section('page-title', 'Notificações')
@section('page-description', 'Avisos operacionais pelo Telegram.')

@section('page-header')
<header class="page-header">
    <div class="page-header__content">
        <h1 class="page-header__title">Notificações</h1>
        <p class="page-header__description">Avisos operacionais pelo Telegram: falhas, atrasos e serviços parados, com aviso de normalização.</p>
    </div>
    <div class="page-header__actions"><a class="btn btn--secondary" href="{{ route('settings.edit') }}">Voltar às configurações</a></div>
</header>
@endsection

@section('content')
@php
    $tz = app(\App\Services\InstanceTimezone::class);
    $fmt = fn ($v) => $v ? $tz->format(\Illuminate\Support\Carbon::parse($v, 'UTC'), 'd/m/Y H:i') : '—';
@endphp
<div class="settings-page stack">
    @if(session('success'))<div class="alert alert--success" role="status">{{ session('success') }}</div>@endif
    @if(session('warning'))<div class="alert alert--warning" role="alert">{{ session('warning') }}</div>@endif
    @error('enabled')<div class="alert alert--warning" role="alert">{{ $message }}</div>@enderror
    @error('backup_copy_enabled')<div class="alert alert--warning" role="alert">{{ $message }}</div>@enderror

    <details class="card settings-card settings-collapsible" id="telegram-alerts" @if($errors->hasAny(['enabled', 'bot_token', 'chat_id', 'thread_id', 'cooldown_minutes', 'maintenance_start', 'maintenance_end', 'daily_time', 'weekly_time', 'weekly_day']) || request('panel') === 'telegram-alerts') open @endif>
        <summary class="card__header">
            <div>
                <h2 class="card__title" id="tg-title">Telegram</h2>
                <p class="card__description">Pendentes: {{ $pending }} · Falhas nas últimas 24 h: {{ $failed24h }} · Último envio: {{ $fmt($lastSent) }}</p>
            </div>
            <span class="settings-collapsible__status"><span class="badge badge--{{ $settings->enabled ? 'success' : 'neutral' }}">{{ $settings->enabled ? 'Canal habilitado' : 'Canal desabilitado' }}</span><x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" /></span>
        </summary>
        <div class="card__body">
            <form method="POST" action="{{ route('settings.notifications.update') }}" class="settings-form">
                @csrf @method('PUT')
                <label class="form-check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings->enabled))> Enviar notificações automáticas</label>

                <div class="form-field">
                    <label class="form-label" for="bot_token">Token do bot</label>
                    <div style="display:flex;gap:.5rem">
                        <input class="form-control" id="bot_token" name="bot_token" type="password" autocomplete="off" placeholder="{{ $settings->bot_token ? '••••••••••••••••' : '123456:ABC…' }}" style="flex:1">
                        @can('settings.manage')
                            <button type="button" class="btn btn--secondary" id="toggle-bot-token" aria-pressed="false" aria-label="Mostrar token" title="Mostrar/ocultar token"><x-icon name="eye" size="sm" /></button>
                        @endcan
                    </div>
                    <small class="form-help">{{ $settings->bot_token ? 'Token configurado. Deixe vazio para manter ou digite outro para trocar.' : 'Crie o bot no @BotFather. O token será guardado cifrado.' }}</small>
                    @error('bot_token')<span class="form-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="chat_id">Chat ID</label>
                    <input class="form-control" id="chat_id" name="chat_id" value="{{ old('chat_id', $settings->chat_id) }}" placeholder="-1001234567890">
                    <small class="form-help">Adicione o bot ao grupo/canal. Em supergrupos o ID começa com -100.</small>
                    @error('chat_id')<span class="form-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="thread_id">ID do tópico (opcional)</label>
                    <input class="form-control" id="thread_id" name="thread_id" type="number" min="1" value="{{ old('thread_id', $settings->thread_id) }}" placeholder="Ex.: 1411">
                    <small class="form-help">Só para supergrupos com tópicos. Deixe vazio para enviar no chat geral. O ID é o número no final do link de uma mensagem do tópico (t.me/c/…/<b>1411</b>/…).</small>
                    @error('thread_id')<span class="form-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="cooldown_minutes">Repetir alerta persistente a cada (minutos)</label>
                    <input class="form-control" id="cooldown_minutes" name="cooldown_minutes" type="number" min="5" max="1440" value="{{ old('cooldown_minutes', $settings->cooldown_minutes) }}" required>
                    @error('cooldown_minutes')<span class="form-error">{{ $message }}</span>@enderror
                </div>
                <fieldset class="form-field">
                    <legend class="form-label">Janela de manutenção ({{ $timezone }})</legend>
                    <label class="form-check"><input type="checkbox" name="maintenance_enabled" value="1" @checked(old('maintenance_enabled', $settings->maintenance_enabled))> Silenciar alertas não críticos neste horário</label>
                    <input class="form-control" type="time" name="maintenance_start" value="{{ old('maintenance_start', $settings->maintenance_start) }}" aria-label="Início" required>
                    <input class="form-control" type="time" name="maintenance_end" value="{{ old('maintenance_end', $settings->maintenance_end) }}" aria-label="Fim" required>
                    <small class="form-help">Alertas críticos continuam sendo enviados; os demais saem após a janela se ainda estiverem ativos.</small>
                </fieldset>
                <fieldset class="form-field stack">
                    <legend class="form-label">Quais avisos enviar</legend>
                    <small class="form-help">Marcado: envia pelo Telegram. Desmarcado: não envia. Todas as opções começam marcadas; você pode alterar quando quiser.</small>
                    @foreach([
                        'alerts_devices_enabled' => ['💾 Backups dos equipamentos', 'Falhas, atrasos e último backup válido.'],
                        'alerts_services_enabled' => ['⚙️ Serviços e execuções', 'Motor, agendador ou execução travada.'],
                        'alerts_resources_enabled' => ['🧠 Memória e 💽 disco', 'RAM a partir de 90% e disco de backups a partir de 85%.'],
                        'alerts_ftp_enabled' => ['📥 Recebimentos FTP', 'Servidor indisponível, login recusado ou arquivo rejeitado.'],
                        'alerts_mega_enabled' => ['☁️ Cópias no MEGA', 'Início, conclusão e falha definitiva de um lote de envios.'],
                        'notices_retention_enabled' => ['🧹 Limpeza de backups', 'Aviso quando a retenção remover backups antigos ou encontrar erros.'],
                    ] as $field => [$label, $help])
                        <input type="hidden" name="{{ $field }}" value="0">
                        <label class="switch-row"><input type="checkbox" name="{{ $field }}" value="1" @checked((bool) old($field, $settings->{$field}))><span><strong>{{ $label }}</strong><small>{{ $help }}</small></span></label>
                    @endforeach
                </fieldset>
                <fieldset class="form-field">
                    <legend class="form-label">Resumos automáticos ({{ $timezone }})</legend>
                    <label class="form-check"><input type="checkbox" name="daily_enabled" value="1" @checked(old('daily_enabled', $settings->daily_enabled))> Resumo diário (dia anterior completo) às</label>
                    <input class="form-control" type="time" name="daily_time" value="{{ old('daily_time', $settings->daily_time) }}" aria-label="Horário do resumo diário">
                    <label class="form-check"><input type="checkbox" name="weekly_enabled" value="1" @checked(old('weekly_enabled', $settings->weekly_enabled))> Resumo semanal (7 dias anteriores) toda</label>
                    <select class="form-control" name="weekly_day" aria-label="Dia do resumo semanal">
                        @foreach(['Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado', 'Domingo'] as $i => $dayName)
                            <option value="{{ $i }}" @selected((int) old('weekly_day', $settings->weekly_day) === $i)>{{ $dayName }}</option>
                        @endforeach
                    </select>
                    <input class="form-control" type="time" name="weekly_time" value="{{ old('weekly_time', $settings->weekly_time) }}" aria-label="Horário do resumo semanal">
                    <small class="form-help">Cada período é enviado uma única vez, mesmo após reinício. O resumo inclui concluídos, falhas, rejeições FTP, remoções por retenção e equipamentos com atenção.</small>
                </fieldset>
                @can('settings.manage')
                    <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Salvar alterações</button></div>
                @endcan
            </form>
            @can('settings.manage')
                <div class="notification-test-actions">
                    <form method="POST" action="{{ route('settings.notifications.test') }}">
                        @csrf
                        <button class="btn btn--secondary" type="submit">Enviar mensagem de teste</button>
                    </form>
                    @foreach(['daily' => 'Prévia do resumo diário', 'weekly' => 'Prévia do resumo semanal'] as $kind => $label)
                        <form method="POST" action="{{ route('settings.notifications.summary-test', $kind) }}">@csrf<button class="btn btn--secondary" type="submit">{{ $label }}</button></form>
                    @endforeach
                </div>
            @endcan
        </div>
    </details>

    <details class="card settings-card settings-collapsible telegram-copy" id="telegram-backup-copy" @if($errors->hasAny(['backup_copy_enabled', 'backup_copy_chat_id', 'backup_copy_thread_id']) || request('panel') === 'backup-copy') open @endif>
        <summary class="card__header">
            <div>
                <h2 class="card__title" id="tg-copy-title">Cópia de backups no Telegram</h2>
                <p class="card__description">Envie uma cópia dos novos backups para um grupo privado, sem configurar cada equipamento.</p>
            </div>
            <span class="settings-collapsible__status"><span class="badge badge--{{ $settings->backup_copy_enabled ? 'success' : 'neutral' }}">{{ $settings->backup_copy_enabled ? 'Ligada' : 'Desligada' }}</span><x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" /></span>
        </summary>
        <div class="card__body telegram-copy__body">
            <div class="telegram-copy__stats" aria-label="Resumo das cópias">
                <div><span>Enviados</span><strong>{{ $copyStats['sent'] }}</strong></div>
                <div><span>Pendentes</span><strong>{{ $copyStats['pending'] }}</strong></div>
                <div><span>Falhas em 24 h</span><strong>{{ $copyStats['failed24h'] }}</strong></div>
                <div><span>Último envio</span><strong>{{ $fmt($copyStats['lastSent']) }}</strong></div>
            </div>
            <div class="telegram-copy__guide">
                <h3>Como funciona</h3>
                <p>Use o bot configurado acima em um supergrupo privado. Informe o Chat ID e, se usar tópicos, o ID do tópico. A cópia vale apenas para backups concluídos após a ativação.</p>
                <p>Arquivos de texto são enviados em <code>.zip</code>; arquivos já compactados seguem no formato original. O limite é de 50 MB por arquivo.</p>
                <p class="telegram-copy__security"><x-icon name="shield" size="sm" /><span>Backups podem conter hashes e dados de acesso. Mantenha o grupo privado e restrito.</span></p>
            </div>
            <form method="POST" action="{{ route('settings.notifications.backup-copy.update') }}" class="settings-form telegram-copy__form" id="backup-copy-form">
                @csrf @method('PUT')
                <label class="switch-row"><input type="checkbox" name="backup_copy_enabled" value="1" @checked(old('backup_copy_enabled', $settings->backup_copy_enabled))><span><strong>Enviar cópias automaticamente</strong><small>Novos backups serão enviados para o destino abaixo.</small></span></label>
                <div class="telegram-copy__fields">
                    <div class="form-field">
                        <label class="form-label" for="backup_copy_chat_id">Chat ID do grupo de backups</label>
                        <input class="form-control" id="backup_copy_chat_id" name="backup_copy_chat_id" value="{{ old('backup_copy_chat_id', $settings->backup_copy_chat_id) }}" placeholder="-1001234567890">
                        @error('backup_copy_chat_id')<span class="form-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="backup_copy_thread_id">ID do tópico (opcional)</label>
                        <input class="form-control" id="backup_copy_thread_id" name="backup_copy_thread_id" type="number" min="1" value="{{ old('backup_copy_thread_id', $settings->backup_copy_thread_id) }}" placeholder="Ex.: 1412">
                        <small class="form-help">Só para supergrupos com tópicos. Vazio = chat geral do grupo.</small>
                        @error('backup_copy_thread_id')<span class="form-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </form>
            @can('settings.manage')
                <div class="notification-copy-actions">
                    <button class="btn btn--secondary btn--sm" type="submit" form="backup-copy-form">Salvar cópia de backups</button>
                    <form method="POST" action="{{ route('settings.notifications.backup-copy.test') }}">
                        @csrf
                        <button class="btn btn--ghost btn--sm" type="submit">Enviar arquivo de teste</button>
                    </form>
                </div>
                <small class="form-help notification-copy-actions__help">Salve antes de testar. O teste envia apenas um arquivo de texto ao grupo.</small>
            @endcan
        </div>
    </details>

</div>
<script>
(() => {
    const input = document.getElementById('bot_token');
    const button = document.getElementById('toggle-bot-token');
    if (!input || !button) return;
    const hasStored = @json((bool) $settings->bot_token);
    let revealedStored = false;
    button.addEventListener('click', async () => {
        if (input.type === 'text') {
            input.type = 'password';
            if (revealedStored) { input.value = ''; revealedStored = false; }
            button.setAttribute('aria-pressed', 'false');
            return;
        }
        if (input.value === '' && hasStored) {
            try {
                const response = await fetch(@json(route('settings.notifications.token.reveal')), {
                    method: 'POST', credentials: 'same-origin',
                    headers: {'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json'},
                });
                if (!response.ok) throw new Error();
                input.value = (await response.json()).token;
                revealedStored = true;
            } catch (e) { alert('Não foi possível exibir o token agora.'); return; }
        }
        input.type = 'text';
        button.setAttribute('aria-pressed', 'true');
    });
})();
</script>
@endsection
