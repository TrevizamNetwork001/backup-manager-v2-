<details class="card settings-card settings-collapsible mega-settings" id="mega-backup" data-mega-progress-url="{{ route('settings.mega-backup.progress') }}" @if($errors->hasAny(['mega', 'folder', 'scheduled_time', 'retention_days', 'retention_count', 'email', 'password', 'mfa']) || request('panel') === 'mega-backup') open @endif>
    <summary class="card__header">
        <div>
            <h2 class="card__title">Backup na nuvem · MEGA</h2>
            <p class="card__description">Cópias criptografadas dos equipamentos e dos dados cadastrados no painel.</p>
        </div>
        <span class="badge badge--{{ $megaBackup->enabled ? 'success' : 'muted' }}">{{ $megaBackup->enabled ? 'Ativo' : 'Desativado' }}</span>
        <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
    </summary>
    <div class="card__body stack">
        <div class="mega-account">
            <div>
                <span class="mega-eyebrow">Conta MEGA</span>
                <strong class="mega-account__email">{{ $megaConnection['email'] ?? (isset($megaConnection['unavailable']) ? 'Serviço indisponível' : 'Nenhuma conta') }}</strong>
                <small>A sessão permanece nesta instalação após reiniciar o servidor.</small>
            </div>
            @if($megaConnection['email'] ?? null)
                <div class="mega-account__actions">
                    <form method="POST" action="{{ route('settings.mega-backup.test') }}">@csrf <button class="btn btn--secondary" type="submit">Testar conexão</button></form>
                    <form method="POST" action="{{ route('settings.mega-backup.disconnect') }}">@csrf <button class="btn btn--secondary" type="submit">Desconectar</button></form>
                </div>
            @endif
        </div>
        @error('mega') <div class="alert alert--warning" role="alert">{{ $message }}</div> @enderror
        @if($megaBackup->last_error)
            <div class="alert alert--warning" role="alert">Última falha: {{ \App\Services\MegaCloudBackup::ERRORS[$megaBackup->last_error] ?? 'Confira o histórico das cópias.' }}</div>
        @endif
        <div class="mega-overview">
            <div class="mega-overview__progress">
                <div class="mega-overview__heading"><span>Progresso dos equipamentos</span><strong data-mega-percent>{{ number_format($megaProgress['percent'] ?? 0, 1, ',', '.') }}%</strong></div>
                <progress data-mega-progress value="{{ $megaProgress['percent'] ?? 0 }}" max="100" aria-label="Progresso dos backups de equipamentos"></progress>
                <p><strong data-mega-verified>{{ $megaProgress['device_verified'] ?? 0 }}</strong> de <strong data-mega-total>{{ $megaProgress['device_total'] ?? 0 }}</strong> cópias verificadas · <span data-mega-pending>{{ $megaProgress['device_pending'] ?? 0 }}</span> na fila · <span data-mega-failed>{{ $megaProgress['device_failed'] ?? 0 }}</span> com falha</p>
            </div>
            <div class="mega-overview__metric"><span>Espaço usado</span><strong data-mega-used>—</strong><small>na conta MEGA</small></div>
            <div class="mega-overview__metric"><span>Espaço livre</span><strong data-mega-free>—</strong><small data-mega-total-space>Consulte o espaço da conta</small></div>
        </div>
        <p class="mega-overview__updated" data-mega-updated>O progresso é atualizado enquanto esta seção estiver aberta.</p>
        <p class="mega-activity">Última tentativa do sistema: <strong>{{ $megaBackup->last_attempt_at ? app(\App\Services\InstanceTimezone::class)->format($megaBackup->last_attempt_at, 'd/m/Y H:i') : 'Ainda não realizada' }}</strong>
            · Último envio verificado: <strong>{{ $megaBackup->last_success_at ? app(\App\Services\InstanceTimezone::class)->format($megaBackup->last_success_at, 'd/m/Y H:i') : 'Nenhum' }}</strong>
            · Cópias do sistema verificadas: <strong data-mega-system>{{ $megaProgress['system_verified'] ?? 0 }}</strong></p>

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
        @endif
        @if(session('mega_usage'))
            <p role="status">{{ session('mega_usage') }}</p>
        @endif

        <form method="POST" action="{{ route('settings.mega-backup.update') }}" class="settings-form stack">
            @csrf
            @method('PUT')
            <div class="mega-section-heading"><h3>O que copiar</h3><p>Escolha os dados que serão enviados para a conta conectada.</p></div>
            <div class="mega-choices">
                <input type="hidden" name="copy_devices" value="0">
                <label class="mega-choice"><input type="checkbox" name="copy_devices" value="1" @checked(old('copy_devices', $megaBackup->copy_devices))><span><strong>Backups dos equipamentos</strong><small>Arquivos organizados por equipamento e data.</small></span></label>
                <input type="hidden" name="copy_system" value="0">
                <label class="mega-choice"><input type="checkbox" name="copy_system" value="1" @checked(old('copy_system', $megaBackup->copy_system))><span><strong>Dados do sistema</strong><small>Cadastros, usuários, políticas, credenciais e configurações.</small></span></label>
            </div>
            <div class="mega-section-heading"><h3>Destino e agendamento</h3><p>Use uma pasta principal diferente para cada instalação que compartilhar a mesma conta MEGA.</p></div>
            <div class="mega-form-grid">
                <div class="form-field">
                    <label class="form-label" for="mega-folder">Pasta principal no MEGA</label>
                    <input class="form-control" id="mega-folder" name="folder" required maxlength="80" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" value="{{ old('folder', $megaBackup->folder) }}">
                    @error('folder') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="mega-time">Horário diário da cópia do sistema</label>
                    <input class="form-control" id="mega-time" name="scheduled_time" type="time" required value="{{ old('scheduled_time', $megaBackup->scheduled_time) }}">
                    @error('scheduled_time') <span class="form-error">{{ $message }}</span> @enderror
                </div>
            </div>
            <p class="mega-path-example">Estrutura: <strong>{{ $megaBackup->folder }} / nome do equipamento / DD-MM-AAAA / arquivo criptografado.bmenc</strong>. O nome do arquivo inclui um identificador para evitar colisões.</p>
            <div class="mega-section-heading"><h3>Exclusão automática</h3><p>Controle a limpeza das cópias antigas no MEGA.</p></div>
            <div class="mega-retention">
                <input type="hidden" name="retention_enabled" value="0">
                <label class="mega-choice"><input type="checkbox" name="retention_enabled" value="1" @checked(old('retention_enabled', $megaBackup->retention_enabled))><span><strong>Excluir automaticamente cópias antigas do MEGA</strong><small>Desligado até você ativar. Os backups locais permanecem intactos.</small></span></label>
                <div class="mega-form-grid">
                    <div class="form-field">
                        <label class="form-label" for="mega-retention-days">Retenção em dias</label>
                        <input class="form-control" id="mega-retention-days" name="retention_days" type="number" min="1" max="3650" required value="{{ old('retention_days', $megaBackup->retention_days) }}">
                        @error('retention_days') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="mega-retention-count">Máximo por equipamento e do sistema</label>
                        <input class="form-control" id="mega-retention-count" name="retention_count" type="number" min="1" max="1000" required value="{{ old('retention_count', $megaBackup->retention_count) }}">
                        @error('retention_count') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <small>Ao ultrapassar qualquer limite, a cópia verificada mais recente de cada equipamento e do sistema continua protegida.</small>
            </div>
            <div class="mega-activation">
                <input type="hidden" name="enabled" value="0">
                <label class="mega-choice"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $megaBackup->enabled))><span><strong>Ativar envio para o MEGA</strong><small>As cópias entram na fila e são enviadas pelo agendador.</small></span></label>
            </div>
            <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Salvar configuração</button></div>
        </form>
        @if($megaBackup->enabled && $megaBackup->copy_system)
            <div class="mega-manual">
                <div>
                    <h3>Cópia manual dos dados do sistema</h3>
                    <p>Solicite uma cópia criptografada dos cadastros e configurações agora, sem alterar o horário diário. O agendador fará o envio ao MEGA.</p>
                </div>
                <form method="POST" action="{{ route('settings.mega-backup.run') }}">@csrf <button class="btn btn--secondary" type="submit">Solicitar cópia agora</button></form>
            </div>
        @endif

        <div class="mega-section-heading"><h3>Últimos resultados</h3><p>As 20 cópias mais recentes concluídas ou com falha.</p></div>
        @if($megaCopies->isEmpty())
            <p>Nenhuma cópia concluída ainda.</p>
        @else
            <div class="table-shell mega-history" role="region" aria-label="Histórico das cópias no MEGA" tabindex="0">
                <table class="data-table">
                    <thead><tr><th>Origem</th><th>Última atividade</th><th>Arquivo original</th><th>Tamanho</th><th>Status</th><th>Ação</th></tr></thead>
                    <tbody>
                        @foreach($megaCopies as $copy)
                            <tr>
                                <td><span class="entity-cell"><strong class="entity-cell__title">{{ $copy->kind === 'system' ? 'Dados do sistema' : ($copy->device_name ?? 'Equipamento removido') }}</strong><small class="entity-cell__meta">{{ $copy->kind === 'system' ? 'Banco e configurações' : 'Equipamento #'.$copy->device_id }}</small></span></td>
                                <td class="tech-value">{{ \Carbon\CarbonImmutable::parse($copy->updated_at, 'UTC')->setTimezone(app(\App\Services\InstanceTimezone::class)->get())->format('d/m/Y H:i') }}</td>
                                <td><span class="mega-history__file" title="{{ $copy->file_name }}">{{ $copy->kind === 'system' ? 'Cópia do sistema' : ($copy->source_filename ?: $copy->file_name) }}</span><small class="mega-history__file-meta">Arquivo criptografado no MEGA</small></td>
                                <td class="tech-value">@if($copy->size_bytes !== null){{ $copy->size_bytes >= 1048576 ? number_format($copy->size_bytes / 1048576, 1, ',', '.').' MB' : number_format($copy->size_bytes / 1024, 1, ',', '.').' KB' }}@else—@endif</td>
                                <td><span class="badge badge--{{ match ($copy->status) { 'verified' => 'success', 'failed' => 'danger', 'deleted' => 'neutral', default => 'warning' } }}">{{ match ($copy->status) { 'verified' => 'Verificada', 'failed' => 'Falhou', 'deleted' => 'Removida', default => 'Pendente' } }}</span></td>
                                <td class="mega-history__action">
                                    @if($copy->status === 'verified')
                                        <a class="btn btn--secondary" href="{{ route('settings.mega-backup.copies.download', $copy->id) }}">Baixar</a>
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
@if($megaConnection['email'] ?? null)
    <script defer src="{{ asset('assets/mega-backup.js') }}?v={{ filemtime(public_path('assets/mega-backup.js')) }}"></script>
@endif
