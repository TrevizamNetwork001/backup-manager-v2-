<?php

namespace App\Services;

use App\Models\BackupArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class MegaCloudBackup
{
    public const ERRORS = [
        'mega_unavailable' => 'O serviço MEGA não está disponível.',
        'mega_timeout' => 'O MEGA não respondeu dentro do prazo.',
        'mega_command_failed' => 'O MEGA recusou a operação. Confira a conta e o espaço disponível.',
        'not_connected' => 'Conecte a conta MEGA novamente.',
        'account_mismatch' => 'A conta MEGA conectada não corresponde à configuração salva. Reconecte a conta.',
        'login_failed' => 'Não foi possível entrar na conta MEGA. Confira os dados e o código de verificação.',
        'login_prompt_failed' => 'O MEGA não abriu a autenticação.',
        'verification_failed' => 'O arquivo baixado do MEGA não corresponde à cópia enviada.',
        'artifact_unavailable' => 'O arquivo local está ausente ou alterado.',
        'database_dump_failed' => 'Não foi possível criar a cópia do banco.',
        'stage_unavailable' => 'A área temporária para envio não está disponível.',
        'unexpected_error' => 'A cópia na nuvem falhou. Confira o histórico.',
    ];

    public function __construct(
        private readonly MegaBridgeClient $bridge,
        private readonly SystemBackupArchive $archive,
        private readonly ArtifactStorage $storage,
        private readonly InstanceTimezone $timezone,
        private readonly NotificationSettings $notificationSettings,
        private readonly NotificationManager $notifications,
        private readonly MegaSystemFingerprint $systemFingerprint,
    ) {}

    public function available(): bool
    {
        return Schema::hasTable('mega_backup_settings');
    }

    public function settings(): ?object
    {
        return $this->available() ? DB::table('mega_backup_settings')->where('id', 1)->first() : null;
    }

    public function connection(): array
    {
        try {
            return $this->bridge->call(['action' => 'status']);
        } catch (Throwable) {
            return ['email' => null, 'unavailable' => true];
        }
    }

    public function connect(string $email, string $password, ?string $mfa): string
    {
        $result = $this->bridge->call([
            'action' => 'connect', 'email' => $email, 'password' => $password, 'mfa' => $mfa,
        ], 130);
        $connected = (string) ($result['email'] ?? '');
        if ($connected === '') {
            throw new RuntimeException('login_failed');
        }
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'account_email' => strtolower($connected), 'enabled' => false,
            'run_requested_at' => null, 'updated_at' => now(),
        ]);

        return $connected;
    }

    public function disconnect(): void
    {
        $this->bridge->call(['action' => 'disconnect'], 40);
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'enabled' => false, 'run_requested_at' => null, 'updated_at' => now(),
        ]);
    }

    public function usage(): string
    {
        $metrics = $this->usageMetrics();
        if ($metrics === null) {
            return 'Conta conectada. O MEGA não informou o espaço disponível.';
        }

        $format = static fn (int $bytes): string => $bytes >= 1073741824
            ? number_format($bytes / 1073741824, 1, ',', '.').' GB'
            : number_format($bytes / 1048576, 1, ',', '.').' MB';

        return 'Espaço usado: '.$format($metrics['used_bytes']).' de '.$format($metrics['total_bytes']).'.';
    }

    /** @return array{used_bytes:int,total_bytes:int,free_bytes:int}|null */
    public function usageMetrics(): ?array
    {
        $output = (string) ($this->bridge->call(['action' => 'usage'], 40)['raw'] ?? '');
        if (! preg_match('/USED STORAGE:\s*(\d+)\s+[0-9.,]+%\s+of\s+(\d+)/i', $output, $matches)) {
            return null;
        }

        $used = (int) $matches[1];
        $total = (int) $matches[2];

        return ['used_bytes' => $used, 'total_bytes' => $total, 'free_bytes' => max(0, $total - $used)];
    }

    /** @return array{device_verified:int,device_pending:int,device_failed:int,device_total:int,system_verified:int,failed_total:int,percent:float} */
    public function progress(): array
    {
        $counts = DB::table('mega_backup_copies')->where('account_email', $this->settings()?->account_email)
            ->whereIn('status', ['pending', 'verified', 'failed'])
            ->selectRaw('kind, status, count(*) as total')->groupBy('kind', 'status')->get()
            ->mapWithKeys(fn (object $row): array => [$row->kind.':'.$row->status => (int) $row->total]);
        $verified = $counts['device:verified'] ?? 0;
        $pending = $counts['device:pending'] ?? 0;
        $failed = $counts['device:failed'] ?? 0;
        $total = $verified + $pending + $failed;

        return [
            'device_verified' => $verified,
            'device_pending' => $pending,
            'device_failed' => $failed,
            'device_total' => $total,
            'system_verified' => $counts['system:verified'] ?? 0,
            'failed_total' => $failed + ($counts['system:failed'] ?? 0),
            'percent' => $pending > 0 && $total > 0 ? round(100 * $verified / $total, 1) : 0.0,
        ];
    }

    public function deleteDeviceCopies(int $deviceId, string $accountEmail): void
    {
        $settings = $this->settings();
        if (! $settings || ! hash_equals((string) $settings->account_email, $accountEmail)) {
            throw new RuntimeException('A conta MEGA mudou. Reconecte a conta usada nas cópias antes de concluir a exclusão.');
        }
        $lock = Cache::lock('mega-cloud-backup', 2400);
        if (! $lock->get()) {
            throw new RuntimeException('Há um envio para o MEGA em andamento. A exclusão será tentada novamente.');
        }
        try {
            $copies = DB::table('mega_backup_copies')->where('account_email', $accountEmail)
                ->where('device_id', $deviceId)->where('kind', 'device')
                ->whereIn('status', ['verified', 'pending', 'failed'])->orderBy('id')->get();
            if ($copies->isEmpty()) {
                return;
            }
            $connection = $this->connection();
            if (strtolower((string) ($connection['email'] ?? '')) !== $accountEmail) {
                throw new RuntimeException('A conta MEGA não está conectada. Reconecte-a para apagar as cópias do equipamento.');
            }
            foreach ($copies as $copy) {
                if ($copy->status === 'verified') {
                    if (! is_string($copy->remote_path) || ! is_string($copy->file_name)
                        || ! str_ends_with($copy->remote_path, '/'.$copy->file_name)
                        || ! str_ends_with($copy->file_name, '.bmenc')) {
                        throw new RuntimeException('Caminho da cópia MEGA inválido; exclusão bloqueada.');
                    }
                    $this->bridge->call(['action' => 'delete', 'remote_path' => $copy->remote_path], 130);
                }
                DB::table('mega_backup_copies')->where('id', $copy->id)->update([
                    'status' => 'deleted', 'updated_at' => now(),
                ]);
            }
        } finally {
            $lock->release();
        }
    }

    /** Runs a bounded amount of work; local backups never depend on the result. */
    public function runIfDue(): ?bool
    {
        $settings = $this->settings();
        if (! $settings?->enabled) {
            return null;
        }
        if (! $settings->account_email) {
            return false;
        }
        $connection = $this->connection();
        $connected = $connection['email'] ?? null;
        if (! is_string($connected) || strtolower($connected) !== $settings->account_email) {
            DB::table('mega_backup_settings')->where('id', 1)->update([
                'last_error' => isset($connection['unavailable']) ? 'mega_unavailable' : 'account_mismatch',
                'updated_at' => now(),
            ]);

            return false;
        }
        $lock = Cache::lock('mega-cloud-backup', 2400);
        if (! $lock->get()) {
            return null;
        }
        try {
            $this->queueDeviceCopies($settings);
            $this->queueSystemCopyIfDue($settings);
            $this->startNotificationBatch($settings);
            $sent = $this->deliverNext($settings);
            $this->finishNotificationBatch($settings);
            $this->applyRetention($settings);

            return $sent;
        } finally {
            $lock->release();
        }
    }

    private function queueDeviceCopies(object $settings): void
    {
        if (! $settings->copy_devices) {
            return;
        }
        $artifacts = BackupArtifact::query()->where('status', 'available')
            ->whereNotNull('validated_at')
            ->where('original_filename', 'not like', '.pureftpd-upload.%')
            ->whereNotIn('device_id', DB::table('device_purge_requests')->select('device_id'))
            ->whereNotIn('id', DB::table('mega_backup_copies')->select('backup_artifact_id')
                ->where('account_email', $settings->account_email)->whereNotNull('backup_artifact_id'))
            ->orderBy('id')->limit(200)->get();
        foreach ($artifacts as $artifact) {
            DB::table('mega_backup_copies')->insertOrIgnore([
                'kind' => 'device', 'account_email' => $settings->account_email,
                'backup_artifact_id' => $artifact->id,
                'device_id' => $artifact->device_id,
                'file_name' => $this->deviceFileName($artifact),
                'status' => 'pending', 'next_attempt_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function queueSystemCopyIfDue(object $settings): void
    {
        if (! $settings->copy_system) {
            return;
        }
        $pending = DB::table('mega_backup_copies')->where('kind', 'system')
            ->where('account_email', $settings->account_email)->where('status', 'pending')->exists();
        if ($pending) {
            if ($settings->run_requested_at) {
                DB::table('mega_backup_settings')->where('id', 1)->update(['run_requested_at' => null, 'updated_at' => now()]);
            }

            return;
        }
        $fingerprint = $this->systemFingerprint->current();
        $urgentFingerprint = $this->systemFingerprint->urgent();
        if (! $settings->run_requested_at) {
            if ($settings->last_system_fingerprint !== null && $settings->last_urgent_fingerprint === null) {
                $sameAsPreviousFormat = hash_equals(
                    $settings->last_system_fingerprint, $this->systemFingerprint->previousFormat());
                if ($sameAsPreviousFormat) {
                    DB::table('mega_backup_settings')->where('id', 1)->update([
                        'last_urgent_fingerprint' => $urgentFingerprint,
                        'last_system_fingerprint' => $fingerprint,
                        'detected_system_fingerprint' => null,
                        'detected_system_at' => null,
                        'updated_at' => now(),
                    ]);

                    return;
                }
            }
            if ($fingerprint === $settings->last_system_fingerprint
                || DB::table('mega_backup_copies')->where('kind', 'system')
                    ->where('account_email', $settings->account_email)->where('status', 'failed')
                    ->where('content_fingerprint', $fingerprint)->exists()) {
                return;
            }
            $lastSystemCopyAt = DB::table('mega_backup_copies')->where('kind', 'system')
                ->where('account_email', $settings->account_email)->where('status', 'verified')->max('verified_at');
            $urgentChange = $settings->last_urgent_fingerprint === null
                || ! hash_equals($settings->last_urgent_fingerprint, $urgentFingerprint);
            $urgentDeletion = $lastSystemCopyAt && DB::table('audit_events')->where('action', 'device.purged')
                ->where('result', 'success')->where('created_at', '>', $lastSystemCopyAt)->exists();
            $dailyDue = $this->dailySystemCopyDue($settings, $lastSystemCopyAt);
            if ($settings->last_system_fingerprint !== null && ! $dailyDue) {
                if (! $urgentChange && ! $urgentDeletion) {
                    return;
                }
                if ($fingerprint !== $settings->detected_system_fingerprint) {
                    DB::table('mega_backup_settings')->where('id', 1)->update([
                        'detected_system_fingerprint' => $fingerprint,
                        'detected_system_at' => now(), 'updated_at' => now(),
                    ]);

                    return;
                }
                if (! $settings->detected_system_at
                    || CarbonImmutable::parse($settings->detected_system_at, 'UTC')->greaterThan(now()->subMinutes(5))) {
                    return;
                }
            }
        }
        $now = $this->timezone->localNow();
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'run_requested_at' => null, 'last_attempt_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('mega_backup_copies')->insert([
            'kind' => 'system', 'account_email' => $settings->account_email,
            'backup_artifact_id' => null, 'device_id' => null,
            'file_name' => 'system-'.$now->utc()->format('Ymd-His').'-'.bin2hex(random_bytes(6)).'.bmdb',
            'content_fingerprint' => $fingerprint,
            'urgent_fingerprint' => $urgentFingerprint,
            'status' => 'pending', 'next_attempt_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function dailySystemCopyDue(object $settings, ?string $lastSystemCopyAt): bool
    {
        $localNow = $this->timezone->localNow();
        $time = preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D', (string) $settings->scheduled_time)
            ? $settings->scheduled_time : '03:30';
        $scheduled = $localNow->setTime((int) substr($time, 0, 2), (int) substr($time, 3, 2));

        return $localNow->greaterThanOrEqualTo($scheduled)
            && (! $lastSystemCopyAt || CarbonImmutable::parse($lastSystemCopyAt, 'UTC')
                ->setTimezone($localNow->getTimezone())->toDateString() < $localNow->toDateString());
    }

    private function deliverNext(object $settings): bool
    {
        $kinds = array_values(array_filter([
            $settings->copy_devices ? 'device' : null,
            $settings->copy_system ? 'system' : null,
        ]));
        if ($kinds === []) {
            return false;
        }
        $copy = DB::table('mega_backup_copies')->where('account_email', $settings->account_email)
            ->whereIn('kind', $kinds)->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())->orderByRaw("case when kind = 'system' then 0 else 1 end")
            ->orderBy('id')->first();
        if (! $copy) {
            return false;
        }
        $stage = null;
        $source = null;
        try {
            $artifact = $copy->kind === 'device' ? BackupArtifact::query()->find($copy->backup_artifact_id) : null;
            if ($artifact && $copy->attempts === 0 && str_starts_with($copy->file_name, 'device-')) {
                $copy->file_name = $this->deviceFileName($artifact);
                DB::table('mega_backup_copies')->where('id', $copy->id)->update([
                    'file_name' => $copy->file_name, 'updated_at' => now(),
                ]);
            }
            $stage = $this->stagePath($copy->file_name);
            $handle = @fopen($stage, 'x');
            if (! $handle) {
                throw new RuntimeException('stage_unavailable');
            }
            fclose($handle);
            chmod($stage, 0640);
            if ($copy->kind === 'device') {
                $check = $artifact && $artifact->status === 'available'
                    ? $this->storage->verify($artifact) : ['result' => 'missing'];
                if (($check['result'] ?? '') !== 'valid') {
                    throw new RuntimeException('artifact_unavailable');
                }
                str_ends_with($copy->file_name, '.gz.bmenc')
                    ? $this->archive->encryptGzipFile($check['path'], $stage)
                    : $this->archive->encryptFile($check['path'], $stage);
            } else {
                $copy->content_fingerprint = $this->systemFingerprint->current();
                $copy->urgent_fingerprint = $this->systemFingerprint->urgent();
                DB::table('mega_backup_copies')->where('id', $copy->id)->update([
                    'content_fingerprint' => $copy->content_fingerprint,
                    'urgent_fingerprint' => $copy->urgent_fingerprint, 'updated_at' => now(),
                ]);
                $source = $this->archive->create();
                if (! copy($source, $stage)) {
                    throw new RuntimeException('stage_unavailable');
                }
            }
            chmod($stage, 0640);
            $size = filesize($stage);
            if ($size === false || $size < 1) {
                throw new RuntimeException('stage_unavailable');
            }
            $sha256 = hash_file('sha256', $stage);
            if ($sha256 === false) {
                throw new RuntimeException('stage_unavailable');
            }
            $remote = $this->remoteDirectory($settings, $copy, $artifact ?? null);
            $result = $this->bridge->call([
                'action' => 'upload', 'local_name' => $copy->file_name,
                'remote_path' => $remote, 'sha256' => $sha256, 'size' => $size,
            ], 2200);
            if (($result['verified'] ?? false) !== true) {
                throw new RuntimeException('verification_failed');
            }
            DB::table('mega_backup_copies')->where('id', $copy->id)->update([
                'status' => 'verified', 'remote_path' => $result['remote_path'],
                'size_bytes' => $size, 'sha256' => $sha256, 'attempts' => $copy->attempts + 1,
                'uploaded_at' => now(), 'verified_at' => now(), 'error_code' => null, 'updated_at' => now(),
            ]);
            DB::table('mega_backup_settings')->where('id', 1)->update([
                'last_success_at' => now(), 'last_error' => null, 'updated_at' => now(),
                ...($copy->kind === 'system' ? [
                    'last_system_fingerprint' => $copy->content_fingerprint,
                    'last_urgent_fingerprint' => $copy->urgent_fingerprint,
                ] : []),
            ]);

            return true;
        } catch (Throwable $error) {
            $code = $this->errorCode($error);
            $attempts = $copy->attempts + 1;
            $finalFailure = $attempts >= 5 || in_array($code, ['artifact_unavailable', 'verification_failed'], true);
            DB::table('mega_backup_copies')->where('id', $copy->id)->update([
                'status' => $finalFailure ? 'failed' : 'pending',
                'attempts' => $attempts,
                'next_attempt_at' => now()->addMinutes(min(60, 2 ** $attempts)),
                'error_code' => $code, 'updated_at' => now(),
            ]);
            DB::table('mega_backup_settings')->where('id', 1)->update([
                'last_error' => $code, 'updated_at' => now(),
            ]);

            return false;
        } finally {
            if ($stage) {
                @unlink($stage);
            }
            if ($source) {
                @unlink($source);
            }
        }
    }

    private function startNotificationBatch(object $settings): void
    {
        if (! $this->notificationSettings->allows('mega') || ! $this->notificationSettings->ready()) {
            return;
        }
        $firstCopyId = DB::table('mega_backup_copies')->where('account_email', $settings->account_email)
            ->where('status', 'pending')->min('id');
        if (! $firstCopyId || DB::table('mega_backup_settings')->where('id', 1)
            ->whereNotNull('notification_batch_started_at')->exists()) {
            return;
        }
        try {
            DB::table('mega_backup_settings')->where('id', 1)->update([
                'notification_batch_started_at' => now(),
                'notification_batch_first_copy_id' => $firstCopyId, 'updated_at' => now(),
            ]);
            $this->notifications->enqueue('notice', "mega:batch:{$firstCopyId}:start", 'info',
                '☁️ Iniciando backup externo para o MEGA',
                'Conteúdo: '.$this->batchContentDescription($settings->account_email, $firstCopyId, ['pending'])
                    .'. Avisarei quando o envio e a verificação terminarem.');
        } catch (Throwable) {
            // Notification errors do not interrupt the backup.
        }
    }

    private function finishNotificationBatch(object $settings): void
    {
        $batch = DB::table('mega_backup_settings')->where('id', 1)
            ->first(['notification_batch_started_at', 'notification_batch_first_copy_id']);
        if (! $batch?->notification_batch_started_at || ! $batch->notification_batch_first_copy_id) {
            return;
        }
        if (DB::table('mega_backup_copies')->where('account_email', $settings->account_email)
            ->where('status', 'pending')->exists()) {
            return;
        }
        try {
            if ($this->notificationSettings->allows('mega') && $this->notificationSettings->ready()) {
                $counts = DB::table('mega_backup_copies')->where('account_email', $settings->account_email)
                    ->where('id', '>=', $batch->notification_batch_first_copy_id)
                    ->whereIn('status', ['verified', 'failed'])
                    ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
                $verified = (int) ($counts['verified'] ?? 0);
                $failed = (int) ($counts['failed'] ?? 0);
                $verifiedText = $verified === 1 ? '1 cópia enviada e verificada' : "{$verified} cópias enviadas e verificadas";
                $failedText = $failed === 1 ? '1 cópia não foi concluída' : "{$failed} cópias não foram concluídas";
                $verifiedContent = $verified > 0 ? $this->batchContentDescription(
                    $settings->account_email, $batch->notification_batch_first_copy_id, ['verified']) : null;
                $failedContent = $failed > 0 ? $this->batchContentDescription(
                    $settings->account_email, $batch->notification_batch_first_copy_id, ['failed']) : null;
                $errorCode = $failed > 0 ? DB::table('mega_backup_copies')
                    ->where('account_email', $settings->account_email)
                    ->where('id', '>=', $batch->notification_batch_first_copy_id)
                    ->where('status', 'failed')->orderByDesc('id')->value('error_code') : null;
                $errorText = $errorCode ? ' Motivo: '.(self::ERRORS[$errorCode] ?? self::ERRORS['unexpected_error']) : '';
                $key = "mega:batch:{$batch->notification_batch_first_copy_id}:finish";
                if (! DB::table('notification_queue')->where('condition_key', $key)->exists()) {
                    $this->notifications->enqueue('notice', $key,
                        $failed > 0 ? 'warning' : 'info',
                        $failed > 0 ? '☁️ Backup externo para o MEGA concluído com falhas'
                            : '☁️ Backup externo para o MEGA concluído com sucesso',
                        ($verifiedContent ? "{$verifiedText}. Conteúdo: {$verifiedContent}." : '')
                        .($failedContent ? " {$failedText}. Conteúdo: {$failedContent}.{$errorText} Confira Backup na nuvem em Configurações." : ''));
                }
            }
            DB::table('mega_backup_settings')->where('id', 1)->update([
                'notification_batch_started_at' => null,
                'notification_batch_first_copy_id' => null, 'updated_at' => now(),
            ]);
        } catch (Throwable) {
            // Notification errors do not interrupt the backup.
        }
    }

    /** @param list<string> $statuses */
    private function batchContentDescription(string $accountEmail, int $firstCopyId, array $statuses): string
    {
        $copies = DB::table('mega_backup_copies')->where('mega_backup_copies.account_email', $accountEmail)
            ->where('mega_backup_copies.id', '>=', $firstCopyId)
            ->whereIn('mega_backup_copies.status', $statuses);
        $systemCount = (clone $copies)->where('mega_backup_copies.kind', 'system')->count();
        $deviceCount = (clone $copies)->where('mega_backup_copies.kind', 'device')->count();
        $parts = [];
        if ($systemCount > 0) {
            $parts[] = 'dados do painel'.($systemCount > 1 ? " ({$systemCount} cópias)" : '');
        }
        if ($deviceCount > 0) {
            $names = (clone $copies)->where('mega_backup_copies.kind', 'device')
                ->join('devices', 'devices.id', '=', 'mega_backup_copies.device_id')
                ->distinct()->orderBy('devices.name')->limit(4)->pluck('devices.name')->all();
            $shown = array_map(fn (string $name): string => mb_strimwidth($name, 0, 50, '…'), array_slice($names, 0, 3));
            $label = $shown ? (count($shown) === 1 ? 'equipamento ' : 'equipamentos ').implode(', ', $shown)
                .(count($names) > 3 ? ' e outros' : '') : 'equipamentos';
            $parts[] = $label.($deviceCount > 1 ? " ({$deviceCount} cópias)" : '');
        }

        return implode('; ', $parts) ?: 'cópias selecionadas';
    }

    private function applyRetention(object $settings): void
    {
        if (! $settings->retention_enabled) {
            return;
        }

        $groups = DB::table('mega_backup_copies')->where('account_email', $settings->account_email)->where('status', 'verified')
            ->select('kind', 'device_id')->distinct()->get();
        foreach ($groups as $group) {
            $query = DB::table('mega_backup_copies')->where('account_email', $settings->account_email)
                ->where('status', 'verified')->where('kind', $group->kind);
            $group->device_id === null ? $query->whereNull('device_id') : $query->where('device_id', $group->device_id);
            $copies = $query->orderByDesc('verified_at')->orderByDesc('id')->get();
            foreach ($copies as $position => $copy) {
                if ($position === 0 || ($position < $settings->retention_count
                    && CarbonImmutable::parse($copy->verified_at, 'UTC')->greaterThan(now()->subDays($settings->retention_days)))) {
                    continue;
                }
                try {
                    $this->bridge->call(['action' => 'delete', 'remote_path' => $copy->remote_path], 130);
                    DB::table('mega_backup_copies')->where('id', $copy->id)->update([
                        'status' => 'deleted', 'updated_at' => now(),
                    ]);
                } catch (Throwable) {
                    return;
                }

                return;
            }
        }
    }

    private function stagePath(string $name): string
    {
        $directory = (string) config('backup.mega_stage');
        if (! preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,180}\z/D', $name)
            || ! is_dir($directory) || ! is_writable($directory)) {
            throw new RuntimeException('stage_unavailable');
        }

        $path = rtrim($directory, '/').'/'.$name;
        if ((is_file($path) || is_link($path)) && ! @unlink($path)) {
            throw new RuntimeException('stage_unavailable');
        }

        return $path;
    }

    private function remoteDirectory(object $settings, object $copy, ?BackupArtifact $artifact): string
    {
        $root = '/'.$settings->folder;
        if ($copy->kind === 'system') {
            return $root.'/Sistema/'.$this->timezone->localNow()->format('d-m-Y');
        }

        $device = $artifact?->device;
        if (! $device) {
            throw new RuntimeException('artifact_unavailable');
        }
        $date = CarbonImmutable::parse($artifact->created_at)->setTimezone($this->timezone->get())->format('d-m-Y');

        return $root.'/'.$this->remoteSegment($device->name, $device->id).'/'.$date;
    }

    private function remoteSegment(string $name, int $id): string
    {
        $slug = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii($name)), '-._');

        return $slug === '' ? 'Equipamento-'.$id : (strlen($slug) > 80 ? substr($slug, 0, 65).'-'.$id : $slug);
    }

    private function deviceFileName(BackupArtifact $artifact): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii((string) $artifact->original_filename));
        $safe = trim((string) $safe, '-._');

        $device = $artifact->device;
        $deviceName = $device ? $this->remoteSegment($device->name, $device->id) : 'Equipamento-'.$artifact->device_id;
        $suffix = preg_match('/_(\d{14}_.+)\z/', $safe, $matches) ? $matches[1] : ($safe !== '' ? $safe : 'backup');

        return substr($deviceName.'_'.$suffix, 0, 140).'-'.$artifact->id.'.gz.bmenc';
    }

    private function errorCode(Throwable $error): string
    {
        $message = $error->getMessage();

        return is_string($message) && array_key_exists($message, self::ERRORS) ? $message : 'unexpected_error';
    }
}
