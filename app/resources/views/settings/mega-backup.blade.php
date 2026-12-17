<details class="card settings-card settings-collapsible" id="mega-backup" @if($errors->hasAny(['mega', 'folder', 'scheduled_time', 'retention_days', 'retention_count', 'email', 'password', 'mfa']) || request('panel') === 'mega-backup') open @endif>
    <summary class="card__header">
        <div>
            <h2 class="card__title">Backup na nuvem · MEGA</h2>
            <p class="card__description">Cópias criptografadas dos equipamentos e dos dados cadastrados no painel.</p>
        </div>
        <span class="badge badge--{{ $megaBackup->enabled ? 'success' : 'muted' }}">{{ $megaBackup->enabled ? 'Ativo' : 'Desativado' }}</span>
        <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
    </summary>
    <div class="card__body stack">
        <p>Conta: <strong>{{ $megaConnection['email'] ?? (isset($megaConnection['unavailable']) ? 'Serviço indisponível' : 'Não conectada') }}</strong></p>
        <p>A senha e o código de verificação são usados somente para conectar. A sessão fica protegida nesta instalação e continua após reiniciar o servidor.</p>
        @error('mega') <div class="alert alert--warning" role="alert">{{ $message }}</div> @enderror
        @if($megaBackup->last_error)
            <div class="alert alert--warning" role="alert">Última falha: {{ \App\Services\MegaCloudBackup::ERRORS[$megaBackup->last_error] ?? 'Confira o histórico das cópias.' }}</div>
        @endif
        <p>Última tentativa do sistema: <strong>{{ $megaBackup->last_attempt_at ? app(\App\Services\InstanceTimezone::class)->format($megaBackup->last_attempt_at, 'd/m/Y H:i') : 'Ainda não realizada' }}</strong>
            · Último envio verificado: <strong>{{ $megaBackup->last_success_at ? app(\App\Services\InstanceTimezone::class)->format($megaBackup->last_success_at, 'd/m/Y H:i') : 'Nenhum' }}</strong></p>

        @if(!($megaConnection['email'] ?? null))
            <form method="POST" action="{{ route('settings.mega-backup.connect') }}" class="settings-form stack" autocomplete="off">
                @csrf
                <div class="form-field">
                    <label class="form-label" for="mega-email">E-mail da conta MEGA</label>
                    <input class="form-control" id="mega-email" name="email" type="email" maxlength="254" required autocomplete="off" value="{{ old('email') }}">
                    @error('email') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="mega-password">Senha MEGA</label>
                    <input class="form-control" id="mega-password" name="password" type="password" maxlength="255" required autocomplete="new-password">
                    @error('password') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="mega-mfa">Código de verificação, se ativado</label>
                    <input class="form-control" id="mega-mfa" name="mfa" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code">
                    @error('mfa') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Conectar MEGA</button></div>
            </form>
        @else
            <div class="settings-form__actions">
                <form method="POST" action="{{ route('settings.mega-backup.test') }}">@csrf <button class="btn btn--secondary" type="submit">Testar conexão e ver espaço</button></form>
                <form method="POST" action="{{ route('settings.mega-backup.disconnect') }}">@csrf <button class="btn btn--secondary" type="submit">Desconectar</button></form>
            </div>
        @endif
        @if(session('mega_usage'))
            <p role="status">{{ session('mega_usage') }}</p>
        @endif

        <form method="POST" action="{{ route('settings.mega-backup.update') }}" class="settings-form stack">
            @csrf
            @method('PUT')
            <div class="form-field">
                <label class="form-label" for="mega-folder">Pasta no MEGA</label>
                <input class="form-control" id="mega-folder" name="folder" required maxlength="80" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" value="{{ old('folder', $megaBackup->folder) }}">
                <small class="form-help">Será criada uma subpasta exclusiva para esta instalação.</small>
                @error('folder') <span class="form-error">{{ $message }}</span> @enderror
            </div>
            <label><input type="checkbox" name="copy_devices" value="1" @checked(old('copy_devices', $megaBackup->copy_devices))> Copiar backups dos equipamentos</label>
            <label><input type="checkbox" name="copy_system" value="1" @checked(old('copy_system', $megaBackup->copy_system))> Copiar cadastros, usuários, políticas, credenciais e configurações</label>
            <div class="form-field">
                <label class="form-label" for="mega-time">Horário diário da cópia do sistema</label>
                <input class="form-control" id="mega-time" name="scheduled_time" type="time" required value="{{ old('scheduled_time', $megaBackup->scheduled_time) }}">
                @error('scheduled_time') <span class="form-error">{{ $message }}</span> @enderror
            </div>
            <div class="form-field">
                <label class="form-label" for="mega-retention-days">Retenção em dias</label>
                <input class="form-control" id="mega-retention-days" name="retention_days" type="number" min="1" max="3650" required value="{{ old('retention_days', $megaBackup->retention_days) }}">
                @error('retention_days') <span class="form-error">{{ $message }}</span> @enderror
            </div>
            <div class="form-field">
                <label class="form-label" for="mega-retention-count">Máximo de cópias por equipamento e do sistema</label>
                <input class="form-control" id="mega-retention-count" name="retention_count" type="number" min="1" max="1000" required value="{{ old('retention_count', $megaBackup->retention_count) }}">
                @error('retention_count') <span class="form-error">{{ $message }}</span> @enderror
            </div>
            <small class="form-help">Quando um limite é ultrapassado, a cópia verificada mais recente de cada equipamento e do sistema continua protegida.</small>
            <label><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $megaBackup->enabled))> Ativar envio para o MEGA</label>
            <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Salvar configuração</button></div>
        </form>
        @if($megaBackup->enabled && $megaBackup->copy_system)
            <form method="POST" action="{{ route('settings.mega-backup.run') }}">@csrf <button class="btn btn--secondary" type="submit">Copiar sistema agora</button></form>
        @endif

        <h3>Andamento das cópias</h3>
        <p>Verificadas: <strong>{{ $megaCopyCounts['verified'] ?? 0 }}</strong> · Na fila: <strong>{{ $megaCopyCounts['pending'] ?? 0 }}</strong> · Com falha: <strong>{{ $megaCopyCounts['failed'] ?? 0 }}</strong></p>
        <h3>Últimos resultados</h3>
        @if($megaCopies->isEmpty())
            <p>Nenhuma cópia concluída ainda.</p>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Tipo</th><th>Arquivo</th><th>Status</th><th>Tamanho</th><th>Ações</th></tr></thead>
                    <tbody>
                        @foreach($megaCopies as $copy)
                            <tr>
                                <td>{{ $copy->kind === 'system' ? 'Sistema' : 'Equipamento #'.$copy->device_id }}</td>
                                <td>{{ $copy->file_name }}</td>
                                <td>{{ match ($copy->status) { 'verified' => 'Verificada', 'failed' => 'Falhou', 'deleted' => 'Removida pela retenção', default => 'Pendente' } }}</td>
                                <td>{{ $copy->size_bytes ? number_format($copy->size_bytes / 1024, 1, ',', '.') . ' KB' : '—' }}</td>
                                <td>
                                    @if($copy->status === 'verified')
                                        <a href="{{ route('settings.mega-backup.copies.download', $copy->id) }}">Baixar</a>
                                    @elseif($copy->status === 'failed')
                                        <form method="POST" action="{{ route('settings.mega-backup.copies.retry', $copy->id) }}">@csrf <button class="btn btn--secondary" type="submit">Tentar novamente</button></form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p>As cópias baixadas são criptografadas. Guarde a APP_KEY fora deste servidor para recuperá-las.</p>
    </div>
</details>
