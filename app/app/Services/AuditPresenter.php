<?php

namespace App\Services;

use App\Models\User;
use App\Support\Rbac;
use Illuminate\Support\Str;

class AuditPresenter
{
    private const SENSITIVE_KEY_NEEDLES = [
        'password', 'passwd', 'pass', 'secret', 'token', 'api_key', 'apikey',
        'authorization', 'cookie', 'app_key', 'private_key', 'credential', 'confirmation_hash',
    ];

    private const ACTION_LABELS = [
        'auth.login' => 'Acesso realizado',
        'auth.login_failed' => 'Tentativa de acesso inválida',
        'auth.login_throttled' => 'Tentativa bloqueada por limite',
        'auth.logout' => 'Sessão encerrada',
        'auth.initial_setup_completed' => 'Configuração do primeiro acesso',
        'api.integration.read' => 'Consulta à API de integração',
        'api.integration.settings_changed' => 'Alteração das configurações da API de integração',
        'api.integration.token.issued' => 'Emissão de token de integração',
        'api.integration.token.revoked' => 'Revogação de token de integração',
        'api.integration.token.deleted' => 'Exclusão de token de integração',
        'report.exported' => 'Exportação de relatório',
        'settings.recovery.app_key_downloaded' => 'Download da chave de recuperação',
        'ftp.account.create' => 'Criação de conta FTP',
        'ftp.account.delete' => 'Excluir conta FTP',
        'ftp.account.delete_with_data' => 'Excluir conta FTP + dados',
        'ftp.account.delete_all' => 'Excluir conta FTP + todos os dados',
        'ftp.account.password_rotated' => 'Rotação de senha FTP',
        'ftp.account.secret_revealed' => 'Consulta de senha FTP',
        'ftp.account.enable' => 'Ativação de conta FTP',
        'ftp.account.disable' => 'Desativação de conta FTP',
        'ftp.backup_policy.prepared' => 'Preparação de backup FTP',
        'ftp.physical.inspect' => 'Inspeção física FTP',
        'ftp.physical.request' => 'Solicitação de inspeção FTP',
        'ftp.access.changed' => 'Alteração das origens permitidas no FTP',
        'ftp.integration_cleanup' => 'Limpeza de integração FTP',
        'backup.content_analyzed' => 'Análise de conteúdo de backup',
        'backup_execution.cancel_requested' => 'Cancelamento de backup solicitado',
        'backup_execution.cancelled' => 'Backup cancelado',
        'backup_execution.claimed' => 'Backup iniciado',
        'backup_execution.failed' => 'Falha no backup',
        'backup_execution.recovered' => 'Execução de backup recuperada',
        'backup_execution.retry_scheduled' => 'Nova tentativa de backup agendada',
        'backup_execution.status_corrected' => 'Status do backup corrigido',
        'backup_execution.succeeded' => 'Backup concluído',
        'backup_policy.association_cleanup' => 'Limpeza de associações de política',
        'backup_policy.association.deactivated' => 'Associação de política desativada',
        'backup_retention.completed' => 'Limpeza por retenção concluída',
        'backup_retention.setting_changed' => 'Alteração da configuração de retenção',
        'credential.secret_revealed' => 'Consulta de credencial',
        'device.backup_method.corrected' => 'Método de backup corrigido',
        'device.ftp_expected_interval.enabled' => 'Monitoramento do intervalo FTP ativado',
        'device.purged' => 'Exclusão completa de equipamento',
        'mikrotik.ftp.install_test_sent' => 'Teste de instalação FTP do MikroTik enviado',
        'mikrotik.ftp.integration_completed' => 'Integração FTP do MikroTik concluída',
        'mikrotik.ftp.integration_failed' => 'Falha na integração FTP do MikroTik',
        'notifications.backup_copy_test' => 'Teste da cópia de backups no Telegram',
        'notifications.backup_copy_updated' => 'Configuração da cópia de backups no Telegram alterada',
        'notifications.settings_updated' => 'Configurações de notificação alteradas',
        'notifications.test_queued' => 'Teste de notificação enfileirado',
        'notifications.token_revealed' => 'Consulta do token de notificação',
        'profile.avatar.updated' => 'Avatar do perfil atualizado',
        'profile.avatar.removed' => 'Avatar do perfil removido',
        'user.created' => 'Criação de usuário',
        'user.updated' => 'Atualização de usuário',
        'user.role_changed' => 'Alteração de papel do usuário',
        'user.permissions_changed' => 'Permissões do operador alteradas',
        'user.enabled' => 'Ativação de usuário',
        'user.disabled' => 'Desativação de usuário',
        'user.deleted' => 'Exclusão de usuário',
        'user.password_reset' => 'Redefinição de senha do usuário',
        'backup_artifact.delete' => 'Excluir artefato de backup',
        'backup_artifact.delete_failed' => 'Falha ao excluir artefato de backup',
    ];

    private const RESULT_LABELS = [
        'success' => ['Sucesso', 'success'],
        'ok' => ['Sucesso', 'success'],
        'completed' => ['Sucesso', 'success'],
        'recognized' => ['Sucesso', 'success'],
        'pending' => ['Pendente', 'warning'],
        'partial' => ['Parcial', 'warning'],
        'warning' => ['Aviso', 'warning'],
        'failed' => ['Falha', 'danger'],
        'failure' => ['Falha', 'danger'],
        'error' => ['Falha', 'danger'],
        'unknown' => ['Desconhecido', 'neutral'],
        'blocked' => ['Bloqueado', 'danger'],
        'puredb_revoked' => ['PureDB revogado', 'info'],
    ];

    private const RESOURCE_TYPE_LABELS = [
        'ftp_account' => 'Conta FTP',
        'application_settings' => 'Configurações da aplicação',
        'credential' => 'Credencial',
        'device' => 'Equipamento',
        'device_backup_policy' => 'Associação de política de backup',
        'site' => 'Site/POP',
        'backup_execution' => 'Execução de backup',
        'backup_artifact' => 'Artefato de backup',
        'user' => 'Usuário',
        'integration_token' => 'Token de integração',
        'notification_settings' => 'Configurações de notificação',
        'system' => 'Sistema',
        'report' => 'Relatório',
    ];

    private const MODE_LABELS = [
        'account' => 'Somente conta',
        'ftp_data' => 'Conta + dados FTP',
        'all' => 'Conta + todos os dados',
    ];

    private const METADATA_KEY_LABELS = [
        'account_id' => 'ID da conta',
        'username' => 'Conta FTP',
        'device_id' => 'ID do equipamento',
        'device_name' => 'Equipamento',
        'purpose' => 'Finalidade',
        'account_uuid' => 'UUID da conta',
        'home_layout' => 'Organização do diretório',
        'chroot' => 'Chroot',
        'mode' => 'Modo',
        'physical' => 'Inspeção física',
        'preserved' => 'Backups preservados',
        'ftp_files_removed' => 'Arquivos FTP removidos',
        'ftp_bytes_removed' => 'Bytes FTP removidos',
        'files_removed' => 'Arquivos removidos',
        'bytes_removed' => 'Bytes removidos',
        'paths_removed' => 'Caminhos removidos',
        'executions_removed' => 'Execuções removidas',
        'artifacts_removed' => 'Artefatos removidos',
        'error' => 'Erro',
        'rollback' => 'Reversão',
        'error_code' => 'Código de erro',
        'code' => 'Código de erro',
        'retry' => 'Nova tentativa',
        'paths_physical_pending' => 'Caminhos físicos pendentes',
        'version' => 'Versão',
        'report' => 'Relatório físico',
        'policy_id' => 'ID da política',
        'association_id' => 'ID da associação',
        'reused_policy' => 'Política reaproveitada',
        'reused_association' => 'Associação reaproveitada',
        'result' => 'Resultado',
        'status' => 'Situação',
        'message' => 'Mensagem',
        'is_active' => 'Ativa',
        'target_user_id' => 'ID do usuário',
        'target_user_name' => 'Usuário',
        'target_user_email' => 'E-mail',
        'old_role' => 'Papel anterior',
        'new_role' => 'Novo papel',
        'old_status' => 'Status anterior',
        'new_status' => 'Novo status',
        'execution_id' => 'ID da execução',
        'relative_path' => 'Caminho relativo',
        'file_existed' => 'Arquivo existia',
        'preserved_execution' => 'Execução preservada',
        'size_bytes' => 'Tamanho',
        'report_type' => 'Tipo de relatório',
        'filters' => 'Filtros',
        'row_count' => 'Quantidade de linhas',
        'format' => 'Formato',
    ];

    private const BYTE_KEYS = ['bytes_removed', 'ftp_bytes_removed', 'size_bytes'];

    private const STATUS_LABELS = [
        'active' => 'Ativo',
        'disabled' => 'Desativado',
    ];

    private const ANALYSIS_MESSAGE_LABELS = [
        'unrecognized_format' => 'Formato não reconhecido pela análise automática. Confira a execução e a integridade do artefato; esse resultado não indica, por si só, falha no backup.',
        'binary_or_unknown_encoding' => 'Conteúdo binário ou codificação não reconhecida pela análise automática.',
        'routeros_export' => 'Exportação de configuração RouterOS reconhecida.',
        'ma5800_config' => 'Configuração Huawei MA5800 reconhecida.',
        'ma5800_without_sysname' => 'Configuração Huawei MA5800 sem identificação do equipamento.',
        'ma5600_config' => 'Configuração Huawei MA5600 reconhecida.',
        'ma5600_without_sysname' => 'Configuração Huawei MA5600 reconhecida. Este arquivo FTP não contém o campo sysname; isso não significa que a OLT esteja sem nome.',
        'huawei_dbv2_uninspected' => 'Arquivo DBv2 Huawei identificado. O conteúdo interno não foi analisado automaticamente.',
        'zip_archive_uninspected' => 'Estrutura ZIP identificada. O conteúdo interno não foi analisado automaticamente.',
        'incomplete_ftp_upload' => 'Arquivo temporário de FTP. O envio não foi concluído; este arquivo não deve ser usado como backup.',
        'zte_c350_config' => 'Configuração ZTE C350 reconhecida.',
        'zte_config_structure_incomplete' => 'Estrutura da configuração ZTE incompleta.',
        'zte_patch_list' => 'Lista de patches ZTE reconhecida.',
        'zte_patch_list_incomplete' => 'Lista de patches ZTE incompleta.',
    ];

    private const ROLE_VALUE_KEYS = ['old_role', 'new_role'];

    private const STATUS_VALUE_KEYS = ['old_status', 'new_status'];

    public function actionLabel(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? $action;
    }

    public function analysisMessageLabel(string $message): string
    {
        return self::ANALYSIS_MESSAGE_LABELS[$message] ?? 'A análise automática não identificou detalhes adicionais.';
    }

    public function resultBadge(string $result, ?string $action = null): array
    {
        if ($result === 'pending' && in_array($action, [
            'ftp.physical.request',
            'ftp.account.delete',
            'ftp.account.delete_with_data',
            'ftp.account.delete_all',
        ], true)) {
            return ['label' => 'Solicitado', 'variant' => 'neutral'];
        }

        if ($action === 'backup.content_analyzed' && $result === 'unknown') {
            return ['label' => 'Formato não reconhecido', 'variant' => 'neutral'];
        }

        [$label, $variant] = self::RESULT_LABELS[$result] ?? [$result, 'neutral'];

        return ['label' => $label, 'variant' => $variant];
    }

    public function resourceTypeLabel(string $resourceType): string
    {
        return self::RESOURCE_TYPE_LABELS[$resourceType] ?? $resourceType;
    }

    public function actorLabel(?User $actor): string
    {
        return $actor?->name ?? 'Sistema';
    }

    public function ipLabel(?string $ipAddress, ?int $actorUserId, string $action): string
    {
        if ($ipAddress) {
            return $ipAddress;
        }

        return $actorUserId === null && ! str_starts_with($action, 'auth.')
            ? 'Ação interna (sem IP)'
            : 'Não informado';
    }

    /**
     * Recursively redacts values behind sensitive keys, defensively — even
     * though producers of audit events should never emit secrets in the first place.
     */
    public function sanitizeMetadata(mixed $metadata): mixed
    {
        if (! is_array($metadata)) {
            return $metadata;
        }

        $sanitized = [];
        foreach ($metadata as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }
            $sanitized[$key] = is_array($value) ? $this->sanitizeMetadata($value) : $value;
        }

        return $sanitized;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);
        foreach (self::SENSITIVE_KEY_NEEDLES as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Builds a flat, human-readable list of [label, value] rows for the metadata
     * detail view. Input must already be sanitized.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function metadataRows(array $sanitizedMetadata, string $prefix = ''): array
    {
        $rows = [];
        foreach ($sanitizedMetadata as $key => $value) {
            $label = $prefix !== '' ? $prefix.' › '.$this->keyLabel((string) $key) : $this->keyLabel((string) $key);

            if (is_array($value)) {
                if ($value === [] || ! $this->isAssociative($value)) {
                    $rows[] = ['label' => $label, 'value' => $this->formatList($value)];
                } else {
                    $rows = array_merge($rows, $this->metadataRows($value, $label));
                }

                continue;
            }

            $rows[] = ['label' => $label, 'value' => $this->formatScalar((string) $key, $value)];
        }

        return $rows;
    }

    private function keyLabel(string $key): string
    {
        return self::METADATA_KEY_LABELS[$key] ?? Str::of($key)->replace('_', ' ')->ucfirst()->toString();
    }

    private function isAssociative(array $value): bool
    {
        return array_keys($value) !== range(0, count($value) - 1);
    }

    private function formatList(array $value): string
    {
        if ($value === []) {
            return '—';
        }
        $scalars = array_filter($value, static fn ($item) => ! is_array($item));
        if (count($scalars) === count($value)) {
            return implode(', ', array_map(static fn ($item) => (string) $item, $value));
        }

        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function formatScalar(string $key, mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Sim' : 'Não';
        }
        if ($value === null) {
            return '—';
        }
        if ($key === 'mode' && is_string($value)) {
            return self::MODE_LABELS[$value] ?? $value;
        }
        if ($key === 'status' && is_string($value)) {
            return match ($value) {
                'recognized' => 'Reconhecido', 'warning' => 'Aviso', 'unknown' => 'Não reconhecido',
                default => $value,
            };
        }
        if ($key === 'message' && is_string($value)) {
            return self::ANALYSIS_MESSAGE_LABELS[$value] ?? $value;
        }
        if (in_array($key, ['code', 'error_code'], true) && is_string($value) && isset(EngineJobService::ERROR_MESSAGES[$value])) {
            return EngineJobService::ERROR_MESSAGES[$value].' ('.$value.')';
        }
        if (in_array($key, self::BYTE_KEYS, true) && is_numeric($value)) {
            return $this->formatBytes((float) $value);
        }
        if (in_array($key, self::ROLE_VALUE_KEYS, true) && is_string($value)) {
            return Rbac::roleLabel($value);
        }
        if (in_array($key, self::STATUS_VALUE_KEYS, true) && is_string($value)) {
            return self::STATUS_LABELS[$value] ?? $value;
        }

        return (string) $value;
    }

    private function formatBytes(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return number_format($bytes, $i === 0 ? 0 : 2, ',', '.').' '.$units[$i];
    }
}
