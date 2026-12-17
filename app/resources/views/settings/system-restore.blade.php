<details class="card settings-card settings-collapsible" id="system-restore" @if($stagedSystemRestore || $errors->hasAny(['archive', 'recovery_key', 'confirmation', 'stage_id']) || request('panel') === 'system-restore') open @endif>
    <summary class="card__header">
        <div>
            <h2 class="card__title">Restaurar dados do sistema</h2>
            <p class="card__description">Carregue uma cópia .bmdb do MEGA e recupere cadastros, usuários, políticas, credenciais e configurações.</p>
        </div>
        <x-icon name="chevron-down" class="settings-collapsible__chevron" size="sm" />
    </summary>
    <div class="card__body stack">
        <p>O arquivo é compactado e criptografado. Informe a APP_KEY da instalação que gerou a cópia; ela não é enviada ao MEGA nem exibida após o envio.</p>
        @if(!$stagedSystemRestore)
            <form method="POST" action="{{ route('settings.recovery.upload') }}" enctype="multipart/form-data" class="settings-form stack" autocomplete="off">
                @csrf
                <div class="mega-section-heading"><h3>1. Enviar e validar</h3><p>Até 8 MB por arquivo. A validação confere a chave, a integridade e a estrutura do banco sem alterar os dados atuais.</p></div>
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
                <div class="settings-form__actions"><button class="btn btn--primary" type="submit">Enviar e validar</button></div>
            </form>
        @else
            <div class="alert alert--success" role="status">Arquivo validado: <strong>{{ $stagedSystemRestore['name'] }}</strong> · {{ number_format($stagedSystemRestore['size'] / 1024, 1, ',', '.') }} KB. A validação expira em uma hora.</div>
            <div class="mega-section-heading"><h3>2. Restaurar</h3><p>Substitui os dados cadastrados neste servidor pelos dados do arquivo. Uma cópia local do banco atual é criada antes da troca. Os arquivos de backup dos equipamentos precisam ser recuperados separadamente.</p></div>
            <form method="POST" action="{{ route('settings.recovery.restore') }}" class="settings-form stack" autocomplete="off">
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
            <form method="POST" action="{{ route('settings.recovery.cancel') }}">@csrf @method('DELETE') <button class="btn btn--secondary" type="submit">Descartar arquivo enviado</button></form>
        @endif
    </div>
</details>
