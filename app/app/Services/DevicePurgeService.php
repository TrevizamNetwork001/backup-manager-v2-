<?php

namespace App\Services;

use App\Models\BackupArtifact;
use App\Models\BackupExecution;
use App\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class DevicePurgeService
{
    public function preview(Device $device): array
    {
        $megaAccount = app(MegaCloudBackup::class)->settings()?->account_email;

        return [
            'credentials' => DB::table('credentials')->where('device_id', $device->id)->count(),
            'associations' => DB::table('device_backup_policies')->where('device_id', $device->id)->count(),
            'executions' => DB::table('backup_executions')->where('device_id', $device->id)->count(),
            'artifacts' => DB::table('backup_artifacts')->where('device_id', $device->id)->count(),
            'ftp_account' => DB::table('ftp_accounts')->where('device_id', $device->id)->exists(),
            'ftp_receipts' => DB::table('ftp_received_files')->whereIn('ftp_account_id',
                DB::table('ftp_accounts')->select('id')->where('device_id', $device->id))->count(),
            'mega_account' => $megaAccount,
            'mega_copies' => $megaAccount ? DB::table('mega_backup_copies')->where('account_email', $megaAccount)
                ->where('device_id', $device->id)->where('kind', 'device')->where('status', 'verified')->count() : 0,
            'pending' => DB::table('device_purge_requests')->where('device_id', $device->id)->first(),
        ];
    }

    public function request(Device $device, string $phrase, int $actor, ?string $ip, bool $deleteMegaCopies = false): void
    {
        DB::transaction(function () use ($device, $phrase, $actor, $ip, $deleteMegaCopies): void {
            $locked = Device::query()->lockForUpdate()->findOrFail($device->id);
            if (! hash_equals('EXCLUIR EQUIPAMENTO '.$locked->name, $phrase)) {
                throw ValidationException::withMessages(['confirmation' => 'Digite a frase de confirmação exatamente como exibida.']);
            }
            if (DB::table('device_purge_requests')->where('device_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['confirmation' => 'A exclusão deste equipamento já está em andamento.']);
            }
            $this->assertIdle($locked->id);
            $megaAccount = null;
            if ($deleteMegaCopies) {
                $impact = $this->preview($locked);
                if (! $impact['mega_account'] || $impact['mega_copies'] === 0) {
                    throw ValidationException::withMessages([
                        'delete_mega_copies' => 'Não há cópias verificadas deste equipamento na conta MEGA conectada.',
                    ]);
                }
                $megaAccount = $impact['mega_account'];
            }
            $account = $locked->ftpAccount;
            if ($account) {
                $ftp = app(FtpAccountDeletionService::class);
                $ftp->request($account, 'all', $ftp->expectedConfirmation($account, 'all'), $actor, $ip);
            }
            $locked->is_active = false;
            $locked->save();
            DB::table('device_purge_requests')->insert([
                'device_id' => $locked->id, 'actor_user_id' => $actor, 'ip_address' => $ip,
                'ftp_account_id' => $account?->id, 'ftp_username' => $account?->username,
                'execution_ids' => json_encode(DB::table('backup_executions')->where('device_id', $locked->id)->pluck('id')->all(), JSON_THROW_ON_ERROR),
                'artifact_ids' => json_encode(DB::table('backup_artifacts')->where('device_id', $locked->id)->pluck('id')->all(), JSON_THROW_ON_ERROR),
                'delete_mega_copies' => $deleteMegaCopies, 'mega_account_email' => $megaAccount,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        if (! $device->ftpAccount()->exists()) {
            try {
                $this->finish($device->id);
            } catch (Throwable $error) {
                Log::error('device_purge_pending', ['device_id' => $device->id, 'error' => $error->getMessage()]);
            }
        }
    }

    public function finish(int $deviceId): void
    {
        $moved = [];
        $completed = null;
        try {
            $pending = DB::table('device_purge_requests')->where('device_id', $deviceId)->first();
            $device = Device::query()->find($deviceId);
            if (! $pending || ! $device || $device->ftpAccount()->exists()) {
                return;
            }
            if ($pending->delete_mega_copies) {
                $this->assertIdle($deviceId);
                foreach (BackupArtifact::query()->where('device_id', $deviceId)->get() as $artifact) {
                    $check = app(ArtifactStorage::class)->verify($artifact);
                    if ($check['result'] !== 'valid' && ! ($check['result'] === 'missing' && $artifact->status !== 'available')) {
                        throw new RuntimeException('Arquivo local não verificável; cópias MEGA preservadas.');
                    }
                }
                app(MegaCloudBackup::class)->deleteDeviceCopies($deviceId, $pending->mega_account_email);
            }
            DB::transaction(function () use ($deviceId, &$moved, &$completed): void {
                $device = Device::query()->lockForUpdate()->find($deviceId);
                if (! $device) {
                    return;
                }
                $request = DB::table('device_purge_requests')->where('device_id', $deviceId)->lockForUpdate()->first();
                if (! $request || $device->ftpAccount()->exists()) {
                    return;
                }
                $this->assertIdle($deviceId);
                $executionIds = array_values(array_unique(array_merge(
                    json_decode($request->execution_ids, true, flags: JSON_THROW_ON_ERROR),
                    DB::table('backup_executions')->where('device_id', $deviceId)->pluck('id')->all(),
                )));
                $artifactIds = array_values(array_unique(array_merge(
                    json_decode($request->artifact_ids, true, flags: JSON_THROW_ON_ERROR),
                    DB::table('backup_artifacts')->where('device_id', $deviceId)->pluck('id')->all(),
                )));
                $credentialIds = DB::table('credentials')->where('device_id', $deviceId)->pluck('id')->all();
                $associationIds = DB::table('device_backup_policies')->where('device_id', $deviceId)->pluck('id')->all();
                $ftpAuditIds = collect(DB::table('ftp_account_audits')->where('device_id', $deviceId)->pluck('ftp_account_id'))
                    ->push($request->ftp_account_id)->filter()->unique()->all();

                foreach (BackupArtifact::query()->where('device_id', $deviceId)->with('backupExecution.backupPolicy')->get() as $artifact) {
                    $check = app(ArtifactStorage::class)->verify($artifact);
                    if ($check['result'] === 'missing' && $artifact->status !== 'available') {
                        continue;
                    }
                    if ($check['result'] !== 'valid') {
                        throw new RuntimeException('Arquivo de backup não atribuível com segurança: '.$artifact->id.' ('.$check['result'].').');
                    }
                    $root = realpath(config('backup.storage_root'));
                    if (! $root || ! str_starts_with($check['path'], $root.'/')) {
                        throw new RuntimeException('Raiz de backup inválida.');
                    }
                    $trash = $root.'/.device-purge-'.$deviceId;
                    if (is_link($trash) || (file_exists($trash) && ! is_dir($trash))) {
                        throw new RuntimeException('Lixeira de exclusão inválida.');
                    }
                    if (! is_dir($trash) && ! mkdir($trash, 0700)) {
                        throw new RuntimeException('Lixeira de exclusão indisponível.');
                    }
                    $destination = $trash.'/'.bin2hex(random_bytes(16));
                    if (! rename($check['path'], $destination)) {
                        throw new RuntimeException('Falha ao isolar arquivo de backup.');
                    }
                    $moved[] = [$check['path'], $destination];
                    DB::table('device_purge_files')->insert([
                        'device_id' => $deviceId, 'relative_path' => substr($destination, strlen($root) + 1),
                        'inode' => $check['inode'], 'size_bytes' => $artifact->size_bytes,
                        'sha256' => $artifact->sha256, 'created_at' => now(),
                    ]);
                }

                DB::table('telegram_backup_sends')->whereIn('backup_artifact_id', $artifactIds)->delete();
                DB::table('backup_artifacts')->where('device_id', $deviceId)->delete();
                DB::table('olt_ftp_integrations')->where('device_id', $deviceId)->delete();
                DB::table('backup_executions')->where('device_id', $deviceId)->delete();
                DB::table('device_backup_policies')->where('device_id', $deviceId)->delete();
                DB::table('credentials')->where('device_id', $deviceId)->delete();
                DB::table('ftp_account_audits')->where('device_id', $deviceId)->delete();

                foreach (['device' => [$deviceId], 'credential' => $credentialIds,
                    'device_backup_policy' => $associationIds, 'backup_execution' => $executionIds,
                    'backup_artifact' => $artifactIds, 'ftp_account' => $ftpAuditIds] as $type => $ids) {
                    if ($ids) {
                        DB::table('audit_events')->where('resource_type', $type)->whereIn('resource_id', array_map('strval', $ids))->delete();
                    }
                }
                DB::table('audit_events')->where('metadata->device_id', $deviceId)->delete();
                DB::table('notification_states')->where('condition_key', 'device:'.$deviceId)->delete();
                DB::table('notification_queue')->where('condition_key', 'device:'.$deviceId)->delete();
                if ($request->ftp_username) {
                    foreach (['ftp-rejected:', 'ftp-auth:'] as $prefix) {
                        DB::table('notification_states')->where('condition_key', $prefix.$request->ftp_username)->delete();
                        DB::table('notification_queue')->where('condition_key', $prefix.$request->ftp_username)->delete();
                    }
                }
                DB::table('device_purge_requests')->where('device_id', $deviceId)->delete();
                $device->delete();
                app(AuditEvents::class)->record('device.purged', 'device', (string) $deviceId, $device->name, 'success', [
                    'executions_removed' => count($executionIds), 'artifacts_removed' => count($artifactIds),
                    'credentials_removed' => count($credentialIds), 'associations_removed' => count($associationIds),
                    'mega_copies_deleted' => (bool) $request->delete_mega_copies,
                ], $request->actor_user_id, $request->ip_address);
                $completed = ['name' => $device->name, 'mega_copies_deleted' => (bool) $request->delete_mega_copies];
            });
        } catch (Throwable $error) {
            foreach (array_reverse($moved) as [$source, $staged]) {
                if (! @rename($staged, $source)) {
                    Log::critical('device_purge_file_restore_failed', ['source' => $source, 'staged' => $staged]);
                }
            }
            DB::table('device_purge_requests')->where('device_id', $deviceId)->update([
                'error' => mb_substr($error->getMessage(), 0, 255), 'updated_at' => now(),
            ]);
            throw $error;
        }
        $this->cleanupStaged();
        if ($completed && app(NotificationSettings::class)->ready() && app(NotificationSettings::class)->allows('devices')) {
            try {
                $remoteCopiesRemain = DB::table('mega_backup_copies')->where('device_id', $deviceId)
                    ->where('kind', 'device')->where('status', 'verified')->exists();
                app(NotificationManager::class)->enqueue('notice', 'device:purged:'.$deviceId, 'info',
                    '🗑️ Equipamento excluído: '.$completed['name'],
                    'Cadastro e arquivos locais removidos.'
                    .($completed['mega_copies_deleted'] ? ' As cópias da conta MEGA selecionada também foram apagadas.'
                        : ($remoteCopiesRemain ? ' As cópias no MEGA foram mantidas.' : '')));
            } catch (Throwable $error) {
                Log::warning('device_purge_notification_failed', ['device_id' => $deviceId, 'error' => $error->getMessage()]);
            }
        }
    }

    public function cleanupStaged(): void
    {
        $root = realpath(config('backup.storage_root'));
        if (! $root || $root === '/' || is_link(config('backup.storage_root'))) {
            return;
        }
        foreach (DB::table('device_purge_files')->orderBy('id')->get() as $file) {
            if (! preg_match('~\A\.device-purge-[1-9][0-9]*/[a-f0-9]{32}\z~D', $file->relative_path) ||
                $file->relative_path !== '.device-purge-'.$file->device_id.'/'.basename($file->relative_path)) {
                Log::critical('device_purge_trash_path_invalid', ['id' => $file->id]);

                continue;
            }
            $path = $root.'/'.$file->relative_path;
            $directory = dirname($path);
            if (is_link($directory) || realpath($directory) !== $directory || is_link($path)) {
                Log::critical('device_purge_trash_path_changed', ['id' => $file->id]);

                continue;
            }
            if (file_exists($path)) {
                $stat = @lstat($path);
                if (! $stat || ! is_file($path) || ($stat['mode'] & 0170000) !== 0100000 ||
                    $stat['nlink'] !== 1 || $stat['ino'] !== (int) $file->inode ||
                    $stat['size'] !== (int) $file->size_bytes ||
                    ! hash_equals(strtolower($file->sha256), hash_file('sha256', $path))) {
                    Log::critical('device_purge_trash_file_changed', ['id' => $file->id]);

                    continue;
                }
                if (! @unlink($path)) {
                    Log::error('device_purge_trash_cleanup_failed', ['id' => $file->id]);

                    continue;
                }
            }
            DB::table('device_purge_files')->where('id', $file->id)->delete();
            if (is_dir($directory) && count(scandir($directory)) === 2) {
                @rmdir($directory);
            }
        }
    }

    private function assertIdle(int $deviceId): void
    {
        if (DB::table('backup_executions')->where('device_id', $deviceId)->whereIn('status', BackupExecution::LIVE_STATUSES)->exists()) {
            throw ValidationException::withMessages(['confirmation' => 'Há um backup em execução ou na fila. Aguarde a conclusão antes de excluir.']);
        }
    }
}
