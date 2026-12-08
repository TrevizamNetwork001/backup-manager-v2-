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

    public const METHODS = ['ssh_pull' => 'Coleta via SSH', 'ftp_push' => 'Envio via FTP', 'a10_system' => 'Backup completo A10'];

    public const ARTIFACT_STATUSES = ['available' => 'Disponível', 'deleted' => 'Removido', 'missing' => 'Ausente', 'invalid' => 'Inválido'];

    public const FTP_STATUSES = [
        'received' => 'Recebido', 'pending' => 'Pendente', 'processing' => 'Em processamento',
        'stored' => 'Armazenado', 'quarantined' => 'Em quarentena', 'failed' => 'Falhou',
        'error' => 'Erro', 'deleted' => 'Removido',
    ];

    public const FTP_ERRORS = [
        'missing_backup_policy' => 'Falta vincular uma política de backup FTP ao equipamento.',
        'invalid_backup_policy' => 'A política de backup FTP está inativa ou incompatível.',
    ];

    public const FTP_LAYOUTS = ['legacy' => 'Legado', 'account' => 'Por conta', 'account_uuid' => 'Por conta'];
}
