@csrf
@isset($backupPolicy) @method('PUT') @endisset
@php($selectedMethod = ($backupPolicy->method ?? null) === 'ftp_push' ? 'ftp_push' : old('method', $backupPolicy->method ?? ''))
@if($editModal ?? false)<input type="hidden" name="return_page" value="{{ request('page') }}">@endif
@if(($createModal ?? false) || ($editModal ?? false))
    <div class="modal__body form-create-modal__body">
@endif

<div class="form-create-grid">
    <div class="form-field form-span-2"><small class="form-help" id="policy-intro-help">{{ $selectedMethod === 'ftp_push' ? 'Defina a retenção dos arquivos recebidos. Vincule esta política ao equipamento; a conta FTP é configurada para cada equipamento.' : 'Crie a regra de backup aqui. Depois de salvar, vincule a política ao equipamento e à credencial na tela de edição.' }}</small></div>
    <div class="form-field form-span-2">
        <label class="form-label" for="name">Nome *</label>
        <input class="form-control" id="name" name="name" type="text" maxlength="255" value="{{ old('name', $backupPolicy->name ?? '') }}" required autofocus>
        <small class="form-help">Nome usado para identificar esta política na lista e nos vínculos.</small>
        @error('name') <span class="form-error">{{ $message }}</span> @enderror
    </div>
    <div class="form-field" data-policy-scope-field @if($selectedMethod === 'ftp_push') hidden @endif><label class="form-label" for="vendor_scope">Fabricante</label><select class="form-control" id="vendor_scope" name="vendor_scope" @if($selectedMethod === 'ftp_push') disabled @endif>
        <option value="">Todos os fabricantes</option>
        @foreach(\App\Models\Device::VENDORS as $vendor)
            <option value="{{ $vendor }}" @selected(old('vendor_scope', $backupPolicy->vendor_scope ?? '') === $vendor)>{{ $vendor }}</option>
        @endforeach
    </select><small class="form-help">Escolha um fabricante para limitar os equipamentos compatíveis; “Todos” permite qualquer fabricante.</small>@error('vendor_scope') <span class="form-error">{{ $message }}</span> @enderror</div>
    <div class="form-field" data-policy-platform-field @if(in_array($selectedMethod, ['ftp_push', 'ssh_pull'], true)) hidden @endif><label class="form-label" for="platform_scope">Tipo de equipamento</label><select class="form-control" id="platform_scope" name="platform_scope" @if(in_array($selectedMethod, ['ftp_push', 'ssh_pull'], true)) disabled @endif>
        <option value="">Todos os tipos</option>
        <option value="network" @selected(old('platform_scope', $backupPolicy->platform_scope ?? '') === 'network')>Equipamento de rede (inclui firewall)</option>
        <option value="olt" @selected(old('platform_scope', $backupPolicy->platform_scope ?? '') === 'olt')>OLT</option>
    </select><small class="form-help">Limita a regra a OLTs ou a equipamentos de rede, como roteadores, switches e firewalls. “Todos” aceita ambos.</small>@error('platform_scope') <span class="form-error">{{ $message }}</span> @enderror</div>
    @if(in_array($backupPolicy->method ?? null, ['ftp_push', 'ssh_pull'], true))
        <input type="hidden" id="method" name="method" value="{{ $backupPolicy->method }}">
    @else
    <div class="form-field"><label class="form-label" for="method">Método *</label><select class="form-control" id="method" name="method" required>
        <option value="" disabled @selected(old('method', $backupPolicy->method ?? '') === '')>Selecione...</option>
        <option value="ssh_pull" @selected(old('method', $backupPolicy->method ?? '') === 'ssh_pull')>Coleta via SSH</option>
        <option value="telnet_pull" @selected(old('method', $backupPolicy->method ?? '') === 'telnet_pull')>Coleta via Telnet</option>
        <option value="ftp_push" @selected(old('method', $backupPolicy->method ?? '') === 'ftp_push')>Envio via FTP</option>
        @if(($backupPolicy->method ?? null) === 'a10_system')
            <option value="a10_system" @selected(old('method', $backupPolicy->method ?? '') === 'a10_system')>Backup completo A10</option>
        @endif
    </select><small class="form-help" id="method-help">SSH ou Telnet: o sistema busca a configuração. FTP: o equipamento envia o arquivo ao servidor.</small>@error('method') <span class="form-error">{{ $message }}</span> @enderror</div>
    @endif
    @if(in_array($backupPolicy->method ?? null, ['ftp_push', 'ssh_pull'], true))
        <input type="hidden" id="artifact_mode" name="artifact_mode" value="config">
    @else
    <div class="form-field" data-policy-artifact-field @if(in_array($selectedMethod, ['ftp_push', 'ssh_pull'], true)) hidden @endif><label class="form-label" for="artifact_mode">Artefato *</label><select class="form-control" id="artifact_mode" name="artifact_mode" required @if(in_array($selectedMethod, ['ftp_push', 'ssh_pull'], true)) disabled @endif>
        <option value="" disabled @selected(old('artifact_mode', $backupPolicy->artifact_mode ?? '') === '')>Selecione...</option>
        <option value="config" @selected(old('artifact_mode', $backupPolicy->artifact_mode ?? '') === 'config')>Configuração</option>
        @if(($backupPolicy->method ?? null) === 'a10_system')
            <option value="binary" @selected(old('artifact_mode', $backupPolicy->artifact_mode ?? '') === 'binary')>Binário</option>
        @endif
    </select><small class="form-help" id="artifact-help">Arquivo de configuração recebido ou coletado do equipamento.</small>@error('artifact_mode') <span class="form-error">{{ $message }}</span> @enderror</div>
    @endif
    @if(($backupPolicy->method ?? null) === 'ftp_push')
        <input type="hidden" id="schedule_type" name="schedule_type" value="manual">
    @else
    <div class="form-field" data-policy-schedule-field @if($selectedMethod === 'ftp_push') hidden @endif><label class="form-label" for="schedule_type">Como o backup começa *</label><select class="form-control" id="schedule_type" name="schedule_type" required @if($selectedMethod === 'ftp_push') disabled @endif>
        <option value="" disabled @selected(old('schedule_type', $backupPolicy->schedule_type ?? '') === '')>Selecione...</option>
        <option value="manual" @selected(old('schedule_type', $backupPolicy->schedule_type ?? '') === 'manual')>{{ old('method', $backupPolicy->method ?? '') === 'ftp_push' ? 'Envio pelo equipamento' : 'Manual' }}</option>
        <option value="daily" @selected(old('schedule_type', $backupPolicy->schedule_type ?? '') === 'daily')>Diário</option>
        <option value="weekly" @selected(old('schedule_type', $backupPolicy->schedule_type ?? '') === 'weekly')>Semanal</option>
        <option value="every_15_days" @selected(old('schedule_type', $backupPolicy->schedule_type ?? '') === 'every_15_days')>A cada 15 dias</option>
    </select><small class="form-help">Manual executa quando solicitado. Para agendar a coleta, escolha diário, semanal ou a cada 15 dias.</small>@error('schedule_type') <span class="form-error">{{ $message }}</span> @enderror</div>
    @endif
    <div id="ftp-manual-note" class="form-field form-span-2" @if(old('method', $backupPolicy->method ?? '') !== 'ftp_push') hidden @endif>
        <small>Use a conta FTP exclusiva do equipamento. Configure no próprio dispositivo o IP do servidor, usuário, senha e, se necessário, o caminho e a frequência de envio. O Backup Manager apenas recebe o arquivo; as instruções de configuração variam por fabricante e modelo.</small>
    </div>
    <div id="ssh-method-note" class="form-field form-span-2" @if(old('method', $backupPolicy->method ?? '') !== 'ssh_pull') hidden @endif>
        <small data-ssh-note="Huawei" hidden>Huawei: o Backup Manager acessa o equipamento por SSH e coleta a configuração conforme o tipo de equipamento vinculado. A execução pode ser manual ou agendada nesta política.</small>
        <small data-ssh-note="MikroTik" hidden>MikroTik: o Backup Manager acessa o RouterOS por SSH e coleta o export da configuração. A execução pode ser manual ou agendada nesta política.</small>
        <small data-ssh-note="VSOL" hidden>VSOL: o Backup Manager acessa o equipamento por SSH e coleta a configuração. A execução pode ser manual ou agendada nesta política.</small>
        <small data-ssh-note="ZTE" hidden>ZTE: o Backup Manager acessa o equipamento por SSH e coleta a configuração. A execução pode ser manual ou agendada nesta política.</small>
        <small data-ssh-note="generic" hidden>O Backup Manager acessa o equipamento por SSH e coleta a configuração. A execução pode ser manual ou agendada nesta política.</small>
    </div>
    <div id="telnet-method-note" class="form-field form-span-2" @if(old('method', $backupPolicy->method ?? '') !== 'telnet_pull') hidden @endif><small>FiberHome OLT: o Backup Manager entra por Telnet e executa enable. Escolha abaixo entre ler show startup-config ou mandar a configuração salva por FTP. Mantenha o autosave ativo.</small></div>
    <div id="fiberhome-transfer-field" class="form-field form-span-2" @if(old('method', $backupPolicy->method ?? '') !== 'telnet_pull') hidden @endif>
        <label class="form-label" for="fiberhome_transfer">Transferência FiberHome</label>
        <select class="form-control" id="fiberhome_transfer" name="fiberhome_transfer">
            <option value="terminal" @selected(old('fiberhome_transfer', $backupPolicy->fiberhome_transfer ?? 'terminal') === 'terminal')>Ler configuração pelo terminal</option>
            <option value="ftp" @selected(old('fiberhome_transfer', $backupPolicy->fiberhome_transfer ?? 'terminal') === 'ftp')>Disparar envio FTP pela OLT</option>
        </select>
        <small class="form-help">FTP exige uma conta de backup FTP exclusiva para esta OLT, portas FTP liberadas e confirmação do arquivo recebido. A senha FTP é enviada no comando Telnet sem criptografia.</small>
    </div>
    <div id="a10-scp-note" class="form-field form-span-2" @if(old('method', $backupPolicy->method ?? '') !== 'a10_system') hidden @endif><small>Backup system do A10: conexão SSH de controle, envio do arquivo binário .tar.gz ao servidor. A execução só termina quando o arquivo é recebido e validado. O driver foi validado no TH1040 com ACOS 4.1.4-GR1-P14; confirme outros modelos e versões antes de usá-los.</small></div>
    <div id="daily-schedule-note" class="form-field form-span-2" @if(old('schedule_type', $backupPolicy->schedule_type ?? '') !== 'daily') hidden @endif><small>Diário: o backup é programado todos os dias, de domingo a sábado, no horário escolhido.</small></div>
    <div class="form-field"><label class="form-label" for="schedule_time">Horário do backup</label><input class="form-control" id="schedule_time" name="schedule_time" type="time" value="{{ old('schedule_time', isset($backupPolicy) ? substr($backupPolicy->schedule_time ?? '', 0, 5) : '') }}"><small class="form-help">Horário local da instância em que o backup será iniciado.</small>@error('schedule_time') <span class="form-error">{{ $message }}</span> @enderror</div>
    <div class="form-field"><label class="form-label" for="schedule_start_date">Primeira data (a cada 15 dias)</label><input class="form-control" id="schedule_start_date" name="schedule_start_date" type="date" value="{{ old('schedule_start_date', $backupPolicy->schedule_start_date ?? '') }}"><small class="form-help">Escolha no calendário. O backup se repetirá a cada 15 dias a partir desta data.</small>@error('schedule_start_date') <span class="form-error">{{ $message }}</span> @enderror</div>
    <div class="form-field"><label class="form-label" for="schedule_weekday">Dia da semana (somente semanal)</label><select class="form-control" id="schedule_weekday" name="schedule_weekday">
        <option value="">Selecione...</option>
        @foreach(\App\Models\BackupPolicy::WEEKDAYS as $day => $label)
            <option value="{{ $day }}" @selected((string) old('schedule_weekday', $backupPolicy->schedule_weekday ?? '') === (string) $day)>{{ $label }}</option>
        @endforeach
    </select><small class="form-help">Aparece no agendamento semanal: escolha em qual dia da semana executar.</small>@error('schedule_weekday') <span class="form-error">{{ $message }}</span> @enderror</div>
    <div class="form-field"><label class="form-label" for="retention_days">Retenção em dias</label><input class="form-control" id="retention_days" name="retention_days" type="number" min="1" value="{{ old('retention_days', $backupPolicy->retention_days ?? '') }}"><small class="form-help">Prazo de guarda. Ex.: 30 remove backups com mais de 30 dias.</small>@error('retention_days') <span class="form-error">{{ $message }}</span> @enderror</div>
    <div class="form-field"><label class="form-label" for="retention_count">Retenção em quantidade</label><input class="form-control" id="retention_count" name="retention_count" type="number" min="1" placeholder="Opcional" value="{{ old('retention_count', $backupPolicy->retention_count ?? '') }}"><small class="form-help">Limite por equipamento. Ex.: 4 mantém até os 4 backups válidos mais recentes.</small>@error('retention_count') <span class="form-error">{{ $message }}</span> @enderror</div>
    <div class="form-field form-span-2"><small class="form-help">Preencha ao menos um campo. Se usar os dois, a limpeza remove um backup ao ultrapassar qualquer limite. O backup válido mais recente de cada equipamento é protegido. Para iniciar a limpeza, confira a prévia em Configurações → Retenção de backups.</small></div>
    <div class="form-field form-span-2"><label class="form-label" for="notes">Observações</label><textarea class="form-control" id="notes" name="notes" rows="4" maxlength="2000">{{ old('notes', $backupPolicy->notes ?? '') }}</textarea><small class="form-help">Opcional. Registre detalhes operacionais para sua equipe.</small>@error('notes') <span class="form-error">{{ $message }}</span> @enderror</div>
    <div class="form-field form-span-2"><input type="hidden" name="is_active" value="0"><label class="switch-row"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $backupPolicy->is_active ?? true))><span><strong>Política ativa</strong><small id="policy-active-help">{{ $selectedMethod === 'ftp_push' ? 'Permite receber arquivos dos equipamentos vinculados.' : 'Permite usar esta política e executar seus backups agendados.' }}</small></span></label></div>
</div>

@if(($createModal ?? false) || ($editModal ?? false))
    </div>
@endif

<div class="form-actions {{ (($createModal ?? false) || ($editModal ?? false)) ? 'modal__footer form-create-modal__footer' : '' }}">
    @if($createModal ?? false)
        <button type="button" class="btn btn--ghost" data-close-policy-create>Cancelar</button>
    @elseif($editModal ?? false)
        <button type="button" class="btn btn--ghost" data-close-policy-edit>Cancelar</button>
    @else
        <a href="{{ route('backup-policies.index') }}" class="btn btn--ghost">Voltar</a>
    @endif
    <button type="submit" class="btn btn--primary">{{ isset($backupPolicy) ? 'Salvar alterações' : 'Cadastrar política' }}</button>
</div>
<script>
function syncPolicyScheduleFields() {
    const schedule = document.getElementById('schedule_type').value;
    const time = document.getElementById('schedule_time');
    const weekday = document.getElementById('schedule_weekday');
    const startDate = document.getElementById('schedule_start_date');
    time.closest('.form-field').hidden = !['daily', 'weekly', 'every_15_days'].includes(schedule);
    time.disabled = !['daily', 'weekly', 'every_15_days'].includes(schedule);
    weekday.closest('.form-field').hidden = schedule !== 'weekly';
    weekday.disabled = schedule !== 'weekly';
    startDate.closest('.form-field').hidden = schedule !== 'every_15_days';
    startDate.disabled = schedule !== 'every_15_days';
    document.getElementById('daily-schedule-note').hidden = schedule !== 'daily';
}
function syncPolicyMethodFields() {
    const ftp = document.getElementById('method').value === 'ftp_push';
    const ssh = document.getElementById('method').value === 'ssh_pull';
    const telnet = document.getElementById('method').value === 'telnet_pull';
    const a10 = document.getElementById('method').value === 'a10_system';
    for (const field of document.querySelectorAll('[data-policy-scope-field], [data-policy-schedule-field]')) {
        field.hidden = ftp;
        field.querySelector('select').disabled = ftp;
    }
    for (const field of document.querySelectorAll('[data-policy-platform-field], [data-policy-artifact-field]')) {
        field.hidden = ftp || ssh;
        field.querySelector('select').disabled = ftp || ssh;
    }
    document.getElementById('policy-intro-help').textContent = ftp
        ? 'Defina a retenção dos arquivos recebidos. Vincule esta política ao equipamento; a conta FTP é configurada para cada equipamento.'
        : 'Crie a regra de backup aqui. Depois de salvar, vincule a política ao equipamento e à credencial na tela de edição.';
    document.getElementById('policy-active-help').textContent = ftp
        ? 'Permite receber arquivos dos equipamentos vinculados.'
        : 'Permite usar esta política e executar seus backups agendados.';
    const methodHelp = document.getElementById('method-help');
    if (methodHelp) methodHelp.textContent = ftp
        ? 'O equipamento envia o arquivo ao servidor FTP.'
        : (a10 ? 'O Backup Manager solicita o backup e recebe o arquivo binário.'
            : 'O Backup Manager acessa o equipamento e coleta a configuração.');
    if (telnet) {
        document.getElementById('vendor_scope').value = 'FiberHome';
        document.getElementById('platform_scope').value = 'olt';
    }
    const schedule = document.getElementById('schedule_type');
    document.getElementById('artifact_mode').value = a10 ? 'binary' : (document.getElementById('method').value ? 'config' : document.getElementById('artifact_mode').value);
    const artifactHelp = document.getElementById('artifact-help');
    if (artifactHelp) artifactHelp.textContent = a10 ? 'Backup completo A10: arquivo binário.' : 'Arquivo de configuração recebido ou coletado do equipamento.';
    if (schedule instanceof HTMLSelectElement) {
        schedule.querySelector('[value="manual"]').textContent = ftp ? 'Envio pelo equipamento' : 'Manual';
    }
    if (ftp) schedule.value = 'manual';
    document.getElementById('ftp-manual-note').hidden = !ftp;
    const vendor = document.getElementById('vendor_scope').value;
    document.getElementById('ssh-method-note').hidden = document.getElementById('method').value !== 'ssh_pull';
    document.getElementById('telnet-method-note').hidden = !telnet;
    document.getElementById('fiberhome-transfer-field').hidden = !telnet;
    const sshNotes = document.querySelectorAll('[data-ssh-note]');
    const hasSpecificSshNote = Array.from(sshNotes).some(note => note.dataset.sshNote === vendor);
    for (const note of sshNotes) {
        note.hidden = note.dataset.sshNote !== (hasSpecificSshNote ? vendor : 'generic');
    }
    document.getElementById('a10-scp-note').hidden = !a10;
    syncPolicyScheduleFields();
}
document.getElementById('method').addEventListener('change', syncPolicyMethodFields);
document.getElementById('vendor_scope').addEventListener('change', syncPolicyMethodFields);
document.getElementById('platform_scope').addEventListener('change', syncPolicyMethodFields);
document.getElementById('schedule_type').addEventListener('change', syncPolicyScheduleFields);
syncPolicyMethodFields();
</script>
