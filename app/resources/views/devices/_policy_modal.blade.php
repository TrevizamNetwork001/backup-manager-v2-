<dialog class="modal form-create-modal device-policy-dialog" id="device-policy-{{ $device->id }}" aria-labelledby="device-policy-title-{{ $device->id }}">
    @php($visibleAssociations = $device->deviceBackupPolicies->filter(fn ($association) => $association->archived_at === null))
    @php($activePolicyCount = $visibleAssociations->filter(fn ($association) => $association->is_active && $association->backupPolicy?->is_active)->count())
    @php($hasActivePolicy = $activePolicyCount > 0)
    @php($compatibleFtpPolicy = $policies->first(fn ($policy) => $device->acceptsFtpPolicy($policy)))
    <div class="modal__surface">
        <div class="modal__header">
            <div>
                <h2 class="modal__title" id="device-policy-title-{{ $device->id }}">Política de backup</h2>
                <p class="modal__description">Gerencie as políticas de {{ $device->name }}.</p>
            </div>
            <button type="button" class="modal__close" data-close-device-policy aria-label="Fechar"><x-icon name="close" /></button>
        </div>
        <div class="modal__body form-create-modal__body device-policy-dialog__body">
            @if(session('policy_device_id') == $device->id && session('success'))
                <div class="alert alert--success" role="status">{{ session('success') }}</div>
            @endif
            @if(session('policy_device_id') == $device->id && session('warning'))
                <div class="alert alert--warning" role="alert">{{ session('warning') }}</div>
            @endif
            @if(old('policy_device_id') == $device->id && $errors->any())
                <div class="alert alert--warning" role="alert">{{ $errors->first() }}</div>
            @endif
            <div class="form-create-grid device-policy-dialog__device">
                <div class="form-field"><span class="form-label">Equipamento</span><div class="device-policy-dialog__readonly">{{ $device->name }}</div></div>
                <div class="form-field"><span class="form-label">IP de gerenciamento</span><div class="device-policy-dialog__readonly">{{ $device->management_ip }}</div></div>
            </div>
            <section class="device-policy-dialog__section" aria-label="Políticas vinculadas">
                <h3 class="device-policy-dialog__section-title">Políticas vinculadas</h3>
                @forelse($visibleAssociations as $association)
                    <div class="device-policy-dialog__association">
                        <div class="device-policy-dialog__association-main">
                            <div class="device-policy-dialog__association-info">
                                <strong>{{ $association->backupPolicy->name }}</strong>
                                <small>{{ \App\Support\OperationalLabels::METHODS[$association->backupPolicy->method] ?? $association->backupPolicy->method }} · {{ $association->backupPolicy->method === 'ftp_push' ? 'Conta FTP do equipamento' : ($association->credential?->name ?? 'Credencial não definida') }}</small>
                            </div>
                            <span class="badge badge--{{ $association->is_active && $association->backupPolicy->is_active ? 'success' : 'neutral' }}">{{ ! $association->backupPolicy->is_active ? 'Política inativa' : ($association->is_active ? 'Ativa' : 'Inativa') }}</span>
                        </div>
                        @if($association->backup_executions_count > 0)
                            <small class="device-policy-dialog__history">{{ $association->backup_executions_count }} {{ $association->backup_executions_count === 1 ? 'execução registrada' : 'execuções registradas' }}</small>
                        @endif
                        <div class="device-policy-dialog__actions">
                            @can('backup_executions.run')
                                @if($device->is_active && $association->is_active && $association->backupPolicy->is_active && in_array($association->backupPolicy->method, ['ssh_pull', 'telnet_pull'], true) && $association->credential?->is_active)
                                    @if($liveExecutionsByDevice->has($device->id))
                                        <a href="{{ route('backup-executions.show', $liveExecutionsByDevice->get($device->id)) }}" class="btn btn--ghost btn--sm">Acompanhar execução</a>
                                    @else
                                        <form method="POST" action="{{ route('backup-policies.associations.executions.store', [$association->backupPolicy, $association]) }}">
                                            @csrf
                                            <input type="hidden" name="run_now" value="1">
                                            <button type="submit" class="btn btn--primary btn--sm">Testar backup {{ $association->backupPolicy->method === 'telnet_pull' ? ($association->backupPolicy->fiberhome_transfer === 'ftp' ? 'Telnet + FTP' : 'Telnet') : 'SSH' }}</button>
                                        </form>
                                    @endif
                                @endif
                                @if(config('backup.a10_enabled') && $device->is_active && $association->is_active && $association->backupPolicy->is_active && $association->backupPolicy->method === 'a10_system' && $association->credential?->is_active)
                                    @if($liveExecutionsByDevice->has($device->id))
                                        <a href="{{ route('backup-executions.show', $liveExecutionsByDevice->get($device->id)) }}" class="btn btn--ghost btn--sm">Acompanhar backup</a>
                                    @else
                                        <form method="POST" action="{{ route('backup-policies.associations.run-a10', [$association->backupPolicy, $association]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn--primary btn--sm">Executar backup A10</button>
                                        </form>
                                    @endif
                                @endif
                            @endcan
                            <form method="POST" action="{{ route('backup-policies.associations.update', [$association->backupPolicy, $association]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="return_to" value="devices"><input type="hidden" name="page" value="{{ $devices->currentPage() }}"><input type="hidden" name="policy_device_id" value="{{ $device->id }}">
                                <input type="hidden" name="is_active" value="{{ $association->is_active ? 0 : 1 }}">
                                <button type="submit" class="btn btn--ghost btn--sm">{{ $association->is_active ? 'Desativar' : 'Ativar' }}</button>
                            </form>
                            <form method="POST" action="{{ route('backup-policies.associations.destroy', [$association->backupPolicy, $association]) }}" onsubmit="return confirm('Remover este vínculo de política? O histórico de backups será preservado.');">
                                @csrf @method('DELETE')
                                <input type="hidden" name="return_to" value="devices"><input type="hidden" name="page" value="{{ $devices->currentPage() }}"><input type="hidden" name="policy_device_id" value="{{ $device->id }}">
                                <button type="submit" class="btn btn--ghost btn--sm table-actions__danger">Remover</button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="muted-text">Nenhuma política vinculada.</p>
                @endforelse
                @if($visibleAssociations->contains(fn ($association) => $association->backup_executions_count > 0))
                    <p class="device-policy-dialog__note">Ao remover um vínculo com histórico, ele sai desta lista e as execuções antigas são preservadas.</p>
                @endif
            </section>
            @if($device->is_active && $device->platform === 'network' && mb_strtolower(trim($device->vendor)) === 'mikrotik' && $compatibleFtpPolicy && ! $device->ftpAccount?->is_active)
                <section class="device-policy-dialog__section" aria-label="Preparar MikroTik FTP">
                    <h3 class="device-policy-dialog__section-title">MikroTik FTP</h3>
                    <p class="device-policy-dialog__note">Para associar esta política, crie e ative a conta FTP do equipamento.</p>
                    @can('ftp.manage')
                        <a class="btn btn--secondary btn--sm" href="{{ $device->ftpAccount ? route('ftp.show', $device->ftpAccount) : route('ftp.index', ['create' => 1, 'device_id' => $device->id]) }}">{{ $device->ftpAccount ? 'Abrir conta FTP' : 'Criar conta FTP' }}</a>
                    @endcan
                </section>
            @endif
            @if($device->is_active && $device->platform === 'network' && mb_strtolower(trim($device->vendor)) === 'huawei' && ! $device->ftpAccount?->is_active)
                <section class="device-policy-dialog__section" aria-label="Preparar Huawei FTP">
                    <h3 class="device-policy-dialog__section-title">Huawei FTP</h3>
                    <p class="device-policy-dialog__note">Crie e ative a conta FTP deste roteador ou switch. O equipamento envia a configuração após uma mudança salva; o Backup Manager recebe o arquivo.</p>
                    @can('ftp.manage')
                        <a class="btn btn--secondary btn--sm" href="{{ $device->ftpAccount ? route('ftp.show', $device->ftpAccount) : route('ftp.index', ['create' => 1, 'device_id' => $device->id]) }}">{{ $device->ftpAccount ? 'Abrir conta FTP' : 'Criar conta FTP' }}</a>
                    @endcan
                </section>
            @endif
            @if($device->is_active && $device->platform === 'network' && mb_strtolower(trim($device->vendor)) === 'hillstone' && $compatibleFtpPolicy && ! $device->ftpAccount?->is_active)
                <section class="device-policy-dialog__section" aria-label="Preparar Hillstone FTP">
                    <h3 class="device-policy-dialog__section-title">Hillstone FTP</h3>
                    <p class="device-policy-dialog__note">Crie uma conta FTP exclusiva para este equipamento. O StoneOS envia a configuração quando detectar uma mudança; o Backup Manager recebe o arquivo.</p>
                    @can('ftp.manage')
                        <a class="btn btn--secondary btn--sm" href="{{ $device->ftpAccount ? route('ftp.show', $device->ftpAccount) : route('ftp.index', ['create' => 1, 'device_id' => $device->id]) }}">{{ $device->ftpAccount ? 'Abrir conta FTP' : 'Criar conta FTP' }}</a>
                    @endcan
                </section>
            @endif
            @if($device->is_active && $device->platform === 'olt' && mb_strtolower(trim($device->vendor)) === 'zte' && $compatibleFtpPolicy && ! $device->ftpAccount?->is_active)
                <section class="device-policy-dialog__section" aria-label="Preparar ZTE FTP">
                    <h3 class="device-policy-dialog__section-title">ZTE FTP</h3>
                    <p class="device-policy-dialog__note">Crie e ative a conta FTP desta OLT. Depois, volte aqui para associar uma política de envio via FTP.</p>
                    @can('ftp.manage')
                        <a class="btn btn--secondary btn--sm" href="{{ $device->ftpAccount ? route('ftp.show', $device->ftpAccount) : route('ftp.index', ['create' => 1, 'device_id' => $device->id]) }}">{{ $device->ftpAccount ? 'Abrir conta FTP' : 'Criar conta FTP' }}</a>
                    @endcan
                </section>
            @endif
            @if($device->is_active && $availablePolicies->isNotEmpty())
                <details class="device-policy-dialog__add" data-device-policy-add @if(! $hasActivePolicy || (old('policy_device_id') == $device->id && old('backup_policy_id'))) open @endif>
                    <summary>{{ $hasActivePolicy ? 'Adicionar outra política' : 'Associar política' }}</summary>
                    <section class="device-policy-dialog__section" aria-label="Associar política">
                    @if($hasActivePolicy)
                        <p class="device-policy-dialog__note">Os vínculos ativos atuais continuam ativos até serem desativados acima.</p>
                    @endif
                    <form method="POST" id="device-policy-form-{{ $device->id }}" action="{{ route('backup-policies.associations.store', $availablePolicies->first()) }}" data-device-policy-form>
                        @csrf
                        <input type="hidden" name="return_to" value="devices"><input type="hidden" name="page" value="{{ $devices->currentPage() }}">
                        <input type="hidden" name="policy_device_id" value="{{ $device->id }}"><input type="hidden" name="device_id" value="{{ $device->id }}"><input type="hidden" name="is_active" value="1">
                        <div class="form-create-grid">
                            <div class="form-field"><label class="form-label" for="device-policy-select-{{ $device->id }}">Política *</label><select class="form-control" id="device-policy-select-{{ $device->id }}" name="backup_policy_id" data-device-policy-select required>
                                <option value="">Selecione uma política</option>
                                @foreach($availablePolicies as $policy)
                                    <option value="{{ $policy->id }}" data-method="{{ $policy->method }}" data-store-url="{{ route('backup-policies.associations.store', $policy) }}" @selected(old('policy_device_id') == $device->id && old('backup_policy_id') == $policy->id)>{{ $policy->name }} · {{ $policy->method === 'ftp_push' ? 'FTP' : ($policy->method === 'telnet_pull' ? 'Telnet' : ($policy->method === 'a10_system' ? 'A10 completo' : 'SSH')) }}</option>
                                @endforeach
                            </select></div>
                            <div class="form-field" data-device-policy-credential-field hidden><label class="form-label" for="device-policy-credential-{{ $device->id }}">Credencial *</label><select class="form-control" id="device-policy-credential-{{ $device->id }}" name="credential_id" data-device-policy-credential disabled>
                                <option value="">Selecione uma credencial</option>
                                @foreach($cliCredentials as $credential)
                                    <option value="{{ $credential->id }}" data-type="{{ $credential->type }}" @selected(old('policy_device_id') == $device->id && old('credential_id') == $credential->id)>{{ $credential->name }} · {{ $credential->username }}</option>
                                @endforeach
                            </select></div>
                        </div>
                    </form>
                    </section>
                </details>
            @elseif(! $hasActivePolicy && ! ($device->platform === 'olt' && mb_strtolower(trim($device->vendor)) === 'zte' && $compatibleFtpPolicy))
                <section class="device-policy-dialog__section" aria-label="Associar política">
                    <h3 class="device-policy-dialog__section-title">Associar política</h3>
                    <p class="muted-text">{{ $device->is_active ? 'Nenhuma política compatível disponível. Confira as políticas ativas e o acesso SSH ou FTP deste equipamento.' : 'Ative o equipamento para associar uma política.' }}</p>
                </section>
            @endif
        </div>
        <div class="modal__footer form-create-modal__footer">
            <button type="button" class="btn btn--ghost" data-close-device-policy>Fechar</button>
            @if($device->is_active && $availablePolicies->isNotEmpty())
                <button type="submit" form="device-policy-form-{{ $device->id }}" class="btn btn--primary" data-device-policy-submit @if($hasActivePolicy && ! old('backup_policy_id')) hidden @endif disabled>Associar política</button>
            @endif
        </div>
    </div>
</dialog>
