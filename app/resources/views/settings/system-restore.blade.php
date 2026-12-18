<details class="card settings-card settings-collapsible system-restore" id="system-restore" @if($stagedSystemRestore || $errors->hasAny(['archive', 'recovery_key', 'current_password', 'confirmation', 'stage_id']) || request('panel') === 'system-restore') open @endif>
    <summary class="card__header">
        <div class="system-restore__heading">
            <span class="system-restore__icon" aria-hidden="true"><x-icon name="backup" size="sm" /></span>
            <div>
            <h2 class="card__title">Restaurar dados do sistema</h2>
            <p class="card__description">Recupere os dados do painel usando uma cópia criptografada .bmdb.</p>
            </div>
        </div>
        <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
    </summary>
    <div class="card__body system-restore__body">
        <div class="system-restore__steps" aria-label="Etapas da restauração">
            <span class="system-restore__step {{ $stagedSystemRestore ? 'is-complete' : 'is-current' }}"><strong>1</strong> Enviar e validar</span>
            <span class="system-restore__step {{ $stagedSystemRestore ? 'is-current' : '' }}"><strong>2</strong> Confirmar restauração</span>
        </div>
        <p class="system-restore__notice"><x-icon name="shield" size="sm" /> A cópia é compactada e criptografada. Use a APP_KEY da instalação que criou o arquivo. A chave não é enviada ao MEGA.</p>
        @if(!$stagedSystemRestore)
            <form method="POST" action="{{ route('settings.recovery.upload') }}" enctype="multipart/form-data" class="settings-form system-restore__panel" autocomplete="off">
                @csrf
                <div class="system-restore__panel-heading"><h3>Enviar uma cópia do sistema</h3><p>Selecione um arquivo .bmdb de até 8 MB. A validação não altera os dados atuais.</p></div>
                <div class="form-field">
                    <label class="form-label" for="restore-archive">Arquivo de backup (.bmdb)</label>
                    <input class="form-control" id="restore-archive" name="archive" type="file" accept=".bmdb" required>
                    @error('archive') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="restore-key">APP_KEY da instalação anterior</label>
                    <input class="form-control" id="restore-key" name="recovery_key" type="password" required autocomplete="off" placeholder="base64:...">
                    @error('recovery_key') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Validar arquivo</button></div>
            </form>
        @else
            <div class="system-restore__validated" role="status"><x-icon name="shield" size="sm" /><div><strong>Arquivo validado</strong><span>{{ $stagedSystemRestore['name'] }} · {{ number_format($stagedSystemRestore['size'] / 1024, 1, ',', '.') }} KB · Validação válida por uma hora</span></div></div>
            <div class="system-restore__panel-heading"><h3>Confirmar restauração</h3><p>Os dados cadastrados neste servidor serão substituídos. Antes disso, o sistema cria uma cópia local do banco atual. Os arquivos dos equipamentos devem ser recuperados separadamente.</p></div>
            <form method="POST" action="{{ route('settings.recovery.restore') }}" class="settings-form system-restore__panel" autocomplete="off">
                @csrf
                <input type="hidden" name="stage_id" value="{{ $stagedSystemRestore['id'] }}">
                <div class="form-field">
                    <label class="form-label" for="restore-password">Sua senha atual</label>
                    <input class="form-control" id="restore-password" name="current_password" type="password" required autocomplete="current-password">
                    @error('current_password') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="form-field">
                    <label class="form-label" for="restore-confirmation">Digite RESTAURAR para confirmar a substituição</label>
                    <input class="form-control" id="restore-confirmation" name="confirmation" type="text" required autocomplete="off" spellcheck="false">
                    @error('confirmation') <span class="form-error">{{ $message }}</span> @enderror
                </div>
                <div class="settings-form__actions"><button class="btn btn--danger" type="submit">Restaurar dados</button></div>
            </form>
            <form method="POST" action="{{ route('settings.recovery.cancel') }}" class="system-restore__cancel">@csrf @method('DELETE') <button class="btn btn--secondary" type="submit">Descartar arquivo enviado</button></form>
        @endif
    </div>
</details>
