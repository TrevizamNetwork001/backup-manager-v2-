<?php

namespace App\Support;

class OperationalLabels
{
    public const EXECUTION_STATUSES = [
        'pending' => 'Pendente', 'queued' => 'Na fila', 'running' => 'Em andamento',
        'succeeded' => 'Concluído', 'failed' => 'Falhou', 'retry_wait' => 'Aguardando nova tentativa',
        'timed_out' => 'Tempo esgotado', 'cancelled' => 'Cancelado',
    ];

    public const EXECUTION_ORIGINS = ['manual' => 'Manual', 'scheduler' => 'Agendamento', 'ftp_received' => 'FTP recebido'];

    public const METHODS = ['ssh_pull' => 'Coleta via SSH', 'telnet_pull' => 'Coleta via Telnet', 'ftp_push' => 'Envio via FTP', 'a10_system' => 'Backup completo A10'];

    public const ARTIFACT_STATUSES = ['available' => 'Disponível', 'deleted' => 'Removido', 'missing' => 'Ausente', 'invalid' => 'Inválido'];

    public const FTP_STATUSES = [
        'received' => 'Recebido', 'pending' => 'Pendente', 'processing' => 'Em processamento',
        'stored' => 'Armazenado', 'quarantined' => 'Em quarentena', 'failed' => 'Falhou',
        'error' => 'Erro', 'deleted' => 'Removido',
    ];

    public const FTP_ERRORS = [
        'missing_backup_policy' => 'Falta vincular uma política de backup FTP ao equipamento.',
        'invalid_backup_policy' => 'A política de backup FTP está inativa ou incompatível.',
        'invalid_name' => 'O nome do arquivo é inválido.',
        'uncorrelated' => 'O arquivo não corresponde a uma execução de backup ativa.',
        'duplicate' => 'Este arquivo já foi recebido.',
        'invalid_file' => 'O arquivo recebido é inválido ou incompatível.',
        'invalid_account' => 'A conta FTP não está pronta ou não pertence ao equipamento.',
        'unsupported_device' => 'O equipamento não aceita backup por FTP.',
        'changed_during_claim' => 'O arquivo mudou durante o recebimento.',
        'processing_failed' => 'Falha ao processar o arquivo recebido.',
        'processing_retry_exhausted' => 'As tentativas de processamento se esgotaram.',
        'metadata_invalid' => 'Os dados de controle do arquivo são inválidos.',
        'FTP_FILE_INVALID' => 'O arquivo recebido é inválido ou incompatível.',
        'FTP_STORAGE_FAILED' => 'Não foi possível guardar o arquivo recebido.',
        'FTP_PROCESSING_RETRY' => 'O processamento será tentado novamente.',
        'FTP_QUARANTINED' => 'O arquivo foi colocado em quarentena.',
    ];

    public const FTP_LAYOUTS = ['legacy' => 'Legado', 'account' => 'Por conta', 'account_uuid' => 'Por conta'];
}
