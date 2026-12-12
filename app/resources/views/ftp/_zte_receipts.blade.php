<section class="ftp-detail-receipts" aria-labelledby="ftp-receipts-title">
    <div class="ftp-detail-receipts__heading"><h2 id="ftp-receipts-title"><x-icon name="file" /> Envios FTP da OLT</h2></div>
    @if($zteReceiptGroups->isEmpty())
        <p class="ftp-detail-empty">Nenhum arquivo recebido.</p>
    @else
        <div class="ftp-detail-accordions">
            @foreach($zteReceiptGroups as $group)
                @php
                    $groupStatus = $group['files']->contains(fn ($file) => $file->status === 'quarantined')
                        ? 'Em quarentena'
                        : ($group['files']->contains(fn ($file) => $file->status === 'processing')
                            ? 'Em processamento'
                            : ($group['stored'] ? 'Armazenado' : 'Atenção'));
                @endphp
                <details class="ftp-detail-accordion">
                    <summary>
                        <x-icon name="file" />
                        <strong>Envio de {{ app(\App\Services\InstanceTimezone::class)->format(\Illuminate\Support\Carbon::parse($group['received_at']), 'd/m/Y H:i:s') }}</strong>
                        <span>{{ $group['files']->count() }} {{ $group['files']->count() === 1 ? 'arquivo' : 'arquivos' }} · {{ $groupStatus }} · {{ $formatSize((int) $group['files']->sum('size_bytes')) }}</span>
                        <x-icon name="chevron-down" class="ftp-detail-chevron" />
                    </summary>
                    <div class="ftp-detail-accordion__body">
                        <div class="table-shell" role="region" aria-label="Arquivos do envio FTP" tabindex="0">
                            <table class="data-table ftp-detail-table">
                                <thead><tr><th>Arquivo</th><th>Tamanho</th><th>Status</th><th>Destino / motivo</th></tr></thead>
                                <tbody>
                                    @foreach($group['files'] as $item)
                                        @php
                                            $destination = $item->relative_path ?? ($item->error_code ? (\App\Support\OperationalLabels::FTP_ERRORS[$item->error_code] ?? $item->error_code) : '—');
                                            if ($item->error_code === 'invalid_file' && ! preg_match('/\.(?:sav|cfg|dat|zip)\z/i', (string) $item->original_filename)) {
                                                $destination = 'Extensão não aceita para backup ZTE. Use .cfg, .dat, .sav ou .zip.';
                                            }
                                        @endphp
                                        <tr>
                                            <td data-label="Arquivo">{{ $item->original_filename }}</td>
                                            <td data-label="Tamanho">{{ $formatSize((int) $item->size_bytes) }}</td>
                                            <td data-label="Status">{{ \App\Support\OperationalLabels::FTP_STATUSES[$item->status] ?? $item->status }}</td>
                                            <td data-label="Destino / motivo"><span class="ftp-detail-destination" title="{{ $destination }}">{{ $destination }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </details>
            @endforeach
        </div>
    @endif
</section>
