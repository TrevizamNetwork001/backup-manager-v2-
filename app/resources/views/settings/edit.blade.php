@extends('layouts.app')

@section('title', 'Configurações — Backup Manager')
@section('page-title', 'Configurações')
@section('page-description', 'Preferências operacionais da instância.')

@section('page-header')
<header class="page-header">
    <div class="page-header__content">
        <h1 class="page-header__title">Configurações</h1>
        <p class="page-header__description">Preferências operacionais da instância.</p>
    </div>
</header>
@endsection

@section('content')
<div class="settings-page stack">
    @if(session('success'))
        <div class="alert alert--success" role="status">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert--warning" role="alert">{{ session('warning') }}</div>
    @endif
    @error('enabled')
        <div class="alert alert--warning" role="alert">{{ $message }}</div>
    @enderror
    @error('ftp_allowed_cidrs')
        <div class="alert alert--warning" role="alert">{{ $message }}</div>
    @enderror
    @error('integration_api_allowed_ips')
        <div class="alert alert--warning" role="alert">{{ $message }}</div>
    @enderror
    @error('integration_token')
        <div class="alert alert--warning" role="alert">{{ $message }}</div>
    @enderror
    @error('system_backup')
        <div class="alert alert--warning" role="alert">{{ $message }}</div>
    @enderror

    @can('settings.manage')
        <details class="card settings-card settings-collapsible settings-recovery" id="recovery-key" @if($errors->has('current_password')) open @endif>
            <summary class="card__header">
                <div class="settings-recovery__heading">
                    <span class="settings-recovery__icon"><x-icon name="key" /></span>
                    <div>
                        <h2 class="card__title">Chave de recuperação da instância</h2>
                        <p class="card__description">Necessária para recuperar credenciais criptografadas após restaurar o banco.</p>
                    </div>
                </div>
                <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
            </summary>
            <div class="card__body settings-recovery__body">
                <div class="settings-recovery__info">
                    <span class="settings-recovery__eyebrow">Arquivo da instância</span>
                    <h3>Onde guardar</h3>
                    <p>Armazene a chave em um cofre fora deste servidor, separada do backup do banco. Ela pertence a esta instalação.</p>
                    <span class="settings-recovery__access"><x-icon name="shield" size="sm" /> Acesso exclusivo de administradores</span>
                </div>
                <div class="settings-recovery__download">
                    <h3>Baixar arquivo</h3>
                    <p>Confirme sua senha para baixar a chave de recuperação.</p>
                    <form method="POST" action="{{ route('settings.recovery.app-key.download') }}" class="settings-form settings-recovery__form">
                        @csrf
                        <div class="form-field">
                            <label class="form-label" for="recovery_current_password">Senha atual da sua conta</label>
                            <input class="form-control" id="recovery_current_password" name="current_password" type="password" autocomplete="current-password" required @error('current_password') aria-invalid="true" aria-describedby="recovery-password-error" @enderror>
                            @error('current_password') <span class="form-error" id="recovery-password-error">{{ $message }}</span> @enderror
                        </div>
                        <div class="settings-form__actions"><button class="btn btn--primary" type="submit"><x-icon name="backup" size="sm" /> Baixar chave de recuperação</button></div>
                    </form>
                </div>
            </div>
        </details>
    @endcan

    @if(config('backup.onedrive_enabled') && auth()->user()->hasRole(\App\Support\Rbac::ROLE_ADMIN))
        <details class="card settings-card settings-collapsible" id="system-backup" @if($errors->hasAny(['account_type', 'client_id', 'client_secret', 'scheduled_time', 'enabled', 'system_backup']) || request('panel') === 'system-backup') open @endif>
            <summary class="card__header">
                <div>
                    <h2 class="card__title">Backup do sistema no OneDrive</h2>
                    <p class="card__description">Cópia criptografada dos cadastros, usuários, políticas, credenciais e configurações.</p>
                </div>
                <span class="badge badge--{{ $systemBackup->enabled ? 'success' : 'muted' }}">{{ $systemBackup->enabled ? 'Ativo' : 'Desativado' }}</span>
                <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
            </summary>
            <div class="card__body stack">
                <p>Entre na sua conta somente na página da Microsoft. O Backup Manager não recebe sua senha do Hotmail ou Microsoft 365. A cópia inclui o banco de dados; os arquivos de backup dos equipamentos e a chave de recuperação devem ser guardados separadamente.</p>
                <p>Conta: <strong>{{ $systemBackup->last_error === 'token_refresh_failed' ? 'Reconexão necessária' : ($systemBackup->refresh_token ? 'Conectada' : 'Não conectada') }}</strong>
                    · Última tentativa: <strong>{{ $systemBackup->last_attempt_at ? app(\App\Services\InstanceTimezone::class)->format($systemBackup->last_attempt_at, 'd/m/Y H:i') : 'Ainda não realizada' }}</strong>
                    · Último envio: <strong>{{ $systemBackup->last_success_at ? app(\App\Services\InstanceTimezone::class)->format($systemBackup->last_success_at, 'd/m/Y H:i') : 'Nenhum' }}</strong></p>
                @if($systemBackup->last_error)
                    <div class="alert alert--warning" role="alert">O último envio falhou. {{ \App\Services\OneDriveSystemBackup::ERRORS[$systemBackup->last_error] ?? 'Confira a conexão e tente novamente.' }}</div>
                @endif
                @if($systemBackup->last_file_name)
                    <p>Último arquivo enviado: <strong>{{ $systemBackup->last_file_name }}</strong></p>
                @endif
                <form method="POST" action="{{ route('settings.system-backup.update') }}" class="settings-form stack">
                    @csrf
                    @method('PUT')
                    <div class="form-field">
                        <label class="form-label" for="system_backup_account_type">Tipo da conta</label>
                        <select class="form-control" id="system_backup_account_type" name="account_type">
                            <option value="personal" @selected(old('account_type', $systemBackup->account_type) === 'personal')>Hotmail, Outlook ou OneDrive pessoal</option>
                            <option value="business" @selected(old('account_type', $systemBackup->account_type) === 'business')>Microsoft 365 corporativo</option>
                        </select>
                        @error('account_type') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="system_backup_client_id">ID da aplicação Microsoft</label>
                        <input class="form-control" id="system_backup_client_id" name="client_id" value="{{ old('client_id', $systemBackup->client_id) }}" required autocomplete="off">
                        @error('client_id') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="system_backup_client_secret">Segredo da aplicação Microsoft</label>
                        <input class="form-control" id="system_backup_client_secret" name="client_secret" type="password" autocomplete="new-password" placeholder="{{ $systemBackup->client_secret ? 'Já configurado; deixe vazio para manter' : 'Cole o segredo da aplicação' }}">
                        <small class="form-help">Este é o segredo do registro da aplicação, não a senha do Hotmail.</small>
                        @error('client_secret') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="system_backup_scheduled_time">Horário diário</label>
                        <input class="form-control" id="system_backup_scheduled_time" name="scheduled_time" type="time" value="{{ old('scheduled_time', $systemBackup->scheduled_time) }}" required>
                        @error('scheduled_time') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $systemBackup->enabled))> Ativar cópia diária</label>
                    @error('enabled') <span class="form-error">{{ $message }}</span> @enderror
                    <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Salvar configuração</button></div>
                </form>
                <div class="settings-form__actions">
                    @if($systemBackup->client_id && $systemBackup->client_secret)
                        <form method="POST" action="{{ route('settings.system-backup.connect') }}">@csrf <button class="btn btn--secondary" type="submit">{{ $systemBackup->refresh_token ? 'Reconectar OneDrive' : 'Conectar OneDrive' }}</button></form>
                    @endif
                    @if($systemBackup->enabled)
                        <form method="POST" action="{{ route('settings.system-backup.run') }}">@csrf <button class="btn btn--secondary" type="submit">Enviar cópia agora</button></form>
                    @endif
                    @if($systemBackup->refresh_token)
                        <form method="POST" action="{{ route('settings.system-backup.disconnect') }}">@csrf <button class="btn btn--secondary" type="submit">Desconectar</button></form>
                    @endif
                </div>
                <p><a href="https://github.com/TrevizamNetwork001/backup-manager-v2-/blob/main/docs/ONEDRIVE_SYSTEM_BACKUP.md" target="_blank" rel="noopener noreferrer">Guia de configuração e recuperação</a></p>
            </div>
        </details>
    @endif

    @if($megaBackup)
        @include('settings.mega-backup')
    @endif
    @if(auth()->user()->hasRole(\App\Support\Rbac::ROLE_ADMIN))
        @include('settings.system-restore')
    @endif

    <details class="card settings-card settings-collapsible" id="timezone-settings" @if($errors->has('timezone') || request('panel') === 'timezone-settings') open @endif>
        <summary class="card__header">
            <div>
                <h2 class="card__title" id="timezone-title">Fuso horário</h2>
                <p class="card__description">Defina a região usada para exibir horários e agendar backups.</p>
            </div>
            <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
        </summary>

        <div class="card__body">
            <p class="settings-current-time">Hora atual: <strong>{{ $currentTime }}</strong> <span>({{ $timezone }})</span></p>

            <form method="POST" action="{{ route('settings.update') }}" class="settings-form">
                @csrf
                @method('PUT')

                <div class="form-field">
                    <label class="form-label" for="timezone">Estado e fuso horário da instância</label>
                    <select class="form-control" id="timezone" name="timezone" required @error('timezone') aria-invalid="true" aria-describedby="timezone-error" @enderror>
                        @foreach($timezoneOptions as $identifier => $region)
                            <option value="{{ $identifier }}" @selected(old('timezone', $timezone) === $identifier)>{{ $region }}</option>
                        @endforeach
                    </select>
                    <small class="form-help">Escolha a região onde o servidor está instalado.</small>
                    @error('timezone') <span class="form-error" id="timezone-error">{{ $message }}</span> @enderror
                </div>

                @can('settings.manage')
                    <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Salvar alterações</button></div>
                @endcan
            </form>
        </div>
    </details>

    <details class="card settings-card settings-collapsible" id="ftp-access" @if($errors->has('ftp_allowed_cidrs') || session('ftp_access_open') || request('panel') === 'ftp-access') open @endif>
        <summary class="card__header">
            <div>
                <h2 class="card__title" id="ftp-access-title">Origens permitidas no FTP</h2>
                <p class="card__description">Restrinja o recebimento às redes e IPs de origem dos equipamentos.</p>
            </div>
            <div class="settings-collapsible__status">
                @if($ftpAccessAvailable)
                    <span id="ftp-access-status" class="badge badge--{{ $ftpAccess['revision'] > 0 && $ftpAccess['revision'] === $ftpAccess['applied_revision'] ? 'success' : 'warning' }}" data-pending-revision="{{ $ftpAccess['revision'] > $ftpAccess['applied_revision'] ? $ftpAccess['revision'] : 0 }}">
                        {{ $ftpAccess['revision'] > 0 && $ftpAccess['revision'] === $ftpAccess['applied_revision'] ? 'Aplicada no firewall' : 'Aguardando aplicação' }}
                    </span>
                @endif
                <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
            </div>
        </summary>
        <div class="card__body">
            @unless($ftpAccessAvailable)
                <p>Esta configuração aguarda a atualização do banco.</p>
            @else
                <p>Informe um IPv4 por linha em formato CIDR; para um endereço único, use <code>/32</code>. A regra cobre a porta 21 e as portas passivas 30000–30009. Use os endereços vistos pelo servidor após o NAT.</p>
                <form method="POST" action="{{ route('settings.ftp-access.update') }}" class="settings-form">
                    @csrf @method('PUT')
                    <div class="form-field">
                        <label class="form-label" for="ftp_allowed_cidrs">Redes e IPs permitidos</label>
                        <textarea class="form-control" id="ftp_allowed_cidrs" name="ftp_allowed_cidrs" rows="7" maxlength="4096" required
                            @cannot('settings.manage') readonly @endcannot>{{ old('ftp_allowed_cidrs', implode("\n", $ftpAccess['cidrs'])) }}</textarea>
                    </div>
                    @can('settings.manage')
                        <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Salvar origens FTP</button></div>
                    @endcan
                </form>
                <p class="form-help">Somente administradores podem alterar esta lista. Uma origem fora dela não consegue iniciar uma nova transferência FTP.</p>
            @endunless
        </div>
    </details>

    <details class="card settings-card settings-collapsible" id="integration-api" @if($errors->hasAny(['integration_api_allowed_ips', 'integration_token', 'name', 'days']) || session('integration_api_open') || request('panel') === 'integration-api') open @endif>
        <summary class="card__header">
            <div>
                <h2 class="card__title" id="integration-api-title">API de integração</h2>
                <p class="card__description">Acesso somente leitura para sistemas externos, com token e IPs permitidos.</p>
            </div>
            <div class="settings-collapsible__status">
                <span class="badge badge--{{ $integrationApiEnabled ? 'success' : 'neutral' }}">
                    {{ $integrationApiEnabled ? 'Ativada' : 'Desativada' }}
                </span>
                <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
            </div>
        </summary>
        <div class="card__body stack">
            @unless($integrationApiAvailable)
                <p class="alert alert--warning" role="status">A configuração da API aguarda a atualização do banco.</p>
            @else
                <p>A API permanece fechada até que um administrador crie um token, informe a origem da integração e a ative. O acesso exige HTTPS.</p>
                <form method="POST" action="{{ route('settings.integration-api.update') }}" class="settings-form">
                    @csrf @method('PUT')
                    <div class="form-field">
                        <label class="form-label" for="integration_api_allowed_ips">IPs de origem permitidos</label>
                        <textarea class="form-control" id="integration_api_allowed_ips" name="integration_api_allowed_ips" rows="4" maxlength="4096" placeholder="192.0.2.10" @cannot('settings.manage') readonly @endcannot>{{ old('integration_api_allowed_ips', implode("\n", $integrationApi['allowed_ips'])) }}</textarea>
                        <small class="form-help">Um IPv4 ou bloco CIDR por linha. Informe o IP público que o servidor vê após o NAT. Lista vazia bloqueia todas as origens.</small>
                    </div>
                    @can('settings.manage')
                        <label class="switch-row"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $integrationApi['enabled']))><span><strong>Ativar API de integração</strong><small>Libera os endpoints de leitura conforme o escopo de cada token e os IPs permitidos.</small></span></label>
                        <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Salvar configuração da API</button></div>
                    @endcan
                </form>

                <div>
                    <h3>Tokens de integração</h3>
                    <p class="form-help">{{ $integrationApi['active_tokens'] }} token(s) ativo(s). O valor completo aparece somente no momento da criação.</p>
                </div>
                @can('settings.manage')
                    <form method="POST" action="{{ route('settings.integration-api.tokens.issue') }}" class="settings-form">
                        @csrf
                        <div class="form-field">
                            <label class="form-label" for="integration_token_name">Nome da integração</label>
                            <input class="form-control" id="integration_token_name" name="name" maxlength="100" value="{{ old('name') }}" placeholder="Ex.: Sistema de operações" required>
                            @error('name') <span class="form-error">{{ $message }}</span> @enderror
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="integration_token_days">Validade em dias</label>
                            <input class="form-control" id="integration_token_days" name="days" type="number" min="1" max="365" value="{{ old('days', 90) }}" required>
                            @error('days') <span class="form-error">{{ $message }}</span> @enderror
                        </div>
                        <label class="switch-row"><input type="hidden" name="no_expiration" value="0"><input id="integration_token_no_expiration" type="checkbox" name="no_expiration" value="1" @checked(old('no_expiration') == '1')><span><strong>Sem expiração</strong><small>O token permanece válido até ser revogado ou excluído.</small></span></label>
                        <div class="form-field">
                            <label class="form-label" for="integration_token_scope">Acesso do token</label>
                            <select class="form-control" id="integration_token_scope" name="scope">
                                <option value="read" @selected(old('scope', 'read') === 'read')>API v1 · resumo operacional</option>
                                <option value="read_extended" @selected(old('scope') === 'read_extended')>API v2 · leitura operacional completa</option>
                                <option value="read_admin" @selected(old('scope') === 'read_admin')>API v2 · leitura administrativa e operacional</option>
                                <option value="read_artifacts" @selected(old('scope') === 'read_artifacts')>API v2 · leitura operacional e arquivos de backup</option>
                            </select>
                            <small class="form-help">Tokens antigos continuam limitados à v1. O escopo administrativo não baixa arquivos. O escopo de arquivos permite baixar backups, que podem conter senhas e configurações sensíveis; crie-o apenas para um consumidor confiável.</small>
                        </div>
                        <div class="settings-form__actions"><button class="btn btn--secondary" type="submit">Criar token de leitura</button></div>
                    </form>
                @endcan
                @if($integrationTokens->isNotEmpty())
                    <div class="integration-token-list">
                        @foreach($integrationTokens as $token)
                            <div class="integration-token-list__item">
                                <div><strong>{{ $token->name }}</strong><p class="form-help">{{ $token->revoked_at ? 'Revogado' : ($token->expires_at?->isPast() ? 'Expirado' : 'Ativo') }} · {{ $token->scope }} · {{ $token->expires_at ? 'válido até '.app(\App\Services\InstanceTimezone::class)->format($token->expires_at, 'd/m/Y H:i') : 'sem expiração' }} · ID {{ $token->id }}</p></div>
                                @can('settings.manage')
                                    <div class="integration-token-list__actions">
                                        @if(!$token->revoked_at)
                                            <form method="POST" action="{{ route('settings.integration-api.tokens.revoke', $token) }}">
                                                @csrf @method('DELETE')
                                                <button class="btn btn--secondary" type="submit">Revogar</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('settings.integration-api.tokens.delete', $token) }}" onsubmit="return confirm('Excluir este token permanentemente? O acesso será interrompido e o histórico de auditoria será preservado.');">
                                            @csrf @method('DELETE')
                                            <button class="btn btn--danger" type="submit" aria-label="Excluir token {{ $token->name }}">Excluir</button>
                                        </form>
                                    </div>
                                @endcan
                            </div>
                        @endforeach
                    </div>
                @endif
            @endunless
        </div>
    </details>

    <details class="card settings-card settings-collapsible" id="retention" @if($retentionPreview || $errors->has('enabled') || request('panel') === 'retention') open @endif>
        <summary class="card__header">
            <div>
                <h2 class="card__title" id="retention-title">Retenção de backups</h2>
                <p class="card__description">Confira o que pode ser removido e controle a limpeza diária.</p>
            </div>
            <span class="settings-collapsible__status"><span class="badge badge--{{ $retentionEnabled ? 'success' : 'neutral' }}">{{ $retentionEnabled ? 'Ligada' : 'Desligada' }}</span><x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" /></span>
        </summary>
        <div class="card__body settings-retention">
            <p>Cada política define por quantos dias e quantos arquivos os backups são guardados. Se os dois limites estiverem preenchidos, um backup pode entrar na limpeza ao ultrapassar qualquer um deles. O backup válido mais recente de cada vínculo é preservado.</p>
            <p>Com a limpeza automática ligada, a verificação ocorre todos os dias às <strong>{{ config('backup.retention_time') }}</strong> ({{ $timezone }}). O controle <strong>Política ativa</strong> liga ou desliga o agendamento de backups; a limpeza é controlada aqui.</p>

            @unless($retentionAvailable)
                <div class="alert alert--warning" role="status">A configuração da retenção aguarda a atualização do banco.</div>
            @else
                @can('settings.manage')
                    <div class="settings-retention__actions">
                        <form method="POST" action="{{ route('settings.retention.preview') }}">
                            @csrf
                            <button class="btn btn--secondary" type="submit">Ver arquivos que seriam removidos</button>
                        </form>
                        @if($retentionEnabled)
                            <form method="POST" action="{{ route('settings.retention.update') }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="enabled" value="0">
                                <button class="btn btn--ghost" type="submit">Desativar limpeza automática</button>
                            </form>
                        @endif
                    </div>
                @endcan

                @if($retentionPreview)
                    @php($previewSummary = $retentionPreview['summary'])
                    @php($previewFresh = now()->timestamp - $retentionPreview['created_at'] <= 600)
                    <div class="settings-retention__preview" role="status">
                        <strong>Prévia da limpeza — nenhum arquivo foi apagado</strong>
                        <dl>
                            <div><dt>Backups que seriam removidos</dt><dd>{{ $previewSummary['candidates'] }}</dd></div>
                            <div><dt>Últimos backups protegidos</dt><dd>{{ $previewSummary['protected_latest'] }}</dd></div>
                            <div><dt>Arquivos ausentes</dt><dd>{{ $previewSummary['missing'] }}</dd></div>
                            <div><dt>Anomalias</dt><dd>{{ $previewSummary['anomalies'] }}</dd></div>
                        </dl>
                        @unless($previewFresh)<p>Esta prévia expirou. Gere outra antes de ligar a limpeza.</p>@endunless
                    </div>
                @endif

                @can('settings.manage')
                    @unless($retentionEnabled)
                        <form method="POST" action="{{ route('settings.retention.update') }}" class="settings-retention__enable">
                            @csrf @method('PATCH')
                            <input type="hidden" name="enabled" value="1">
                            @if($retentionPreview && $previewFresh)
                                <label class="switch-row"><input type="checkbox" name="confirmed" value="1" required><span><strong>Conferi a prévia</strong><small>Entendo que, após ligar, a rotina diária poderá remover os backups que ultrapassarem os limites das políticas.</small></span></label>
                            @else
                                <p class="form-help">Para ativar, veja primeiro os arquivos que seriam removidos.</p>
                            @endif
                            <button class="btn btn--primary" type="submit" @disabled(!$retentionPreview || !$previewFresh)>Ativar limpeza automática</button>
                        </form>
                    @endunless
                @endcan
            @endunless
        </div>
    </details>
</div>
<script>
    (() => {
        const noExpiration = document.getElementById('integration_token_no_expiration');
        const days = document.getElementById('integration_token_days');
        if (!noExpiration || !days) return;
        const syncExpiration = () => {
            days.closest('.form-field').hidden = noExpiration.checked;
            days.disabled = noExpiration.checked;
            days.required = !noExpiration.checked;
        };
        noExpiration.addEventListener('change', syncExpiration);
        syncExpiration();
    })();
    (() => {
        const status = document.getElementById('ftp-access-status');
        if (!status || Number(status.dataset.pendingRevision) === 0) return;
        const pendingRevision = Number(status.dataset.pendingRevision);
        const check = async () => {
            try {
                const response = await fetch(@json(route('settings.ftp-access.status')), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (response.ok) {
                    const current = await response.json();
                    if (current.applied && current.revision === pendingRevision) {
                        status.textContent = 'Aplicada no firewall';
                        status.classList.replace('badge--warning', 'badge--success');
                        return;
                    }
                }
            } catch (_) {
                // A próxima consulta tenta novamente.
            }
            window.setTimeout(check, 2000);
        };
        check();
    })();
</script>
@endsection
