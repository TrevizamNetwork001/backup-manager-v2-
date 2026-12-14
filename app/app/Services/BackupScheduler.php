<?php

namespace App\Services;

use App\Models\BackupExecution;
use App\Models\DeviceBackupPolicy;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class BackupScheduler
{
    public function __construct(private readonly InstanceTimezone $timezone) {}

    public function run(?CarbonInterface $now = null): int
    {
        $nowUtc = $now ? CarbonImmutable::instance($now)->utc() : CarbonImmutable::now('UTC');
        $localNow = $nowUtc->setTimezone($this->timezone->get());
        $grace = (int) config('backup.scheduler_grace_minutes');
        if ($grace < 1 || $grace > 60) {
            throw new \InvalidArgumentException('Janela do scheduler inválida.');
        }

        $created = 0;
        DeviceBackupPolicy::query()->with(['backupPolicy', 'device.ftpAccount', 'credential'])
            ->where('is_active', true)
            ->whereHas('backupPolicy', fn ($q) => $q->where('is_active', true)
                ->whereIn('method', config('backup.a10_enabled') ? ['ssh_pull', 'telnet_pull', 'a10_system'] : ['ssh_pull', 'telnet_pull'])
                ->whereIn('schedule_type', ['daily', 'weekly', 'every_15_days']))
            ->whereHas('device', fn ($q) => $q->where('is_active', true))
            ->orderBy('id')->chunkById(100, function ($associations) use ($localNow, $nowUtc, $grace, &$created) {
                foreach ($associations as $association) {
                    $policy = $association->backupPolicy;
                    // Defence against legacy rows and policy changes after the query.
                    if (! in_array($policy->method, config('backup.a10_enabled') ? ['ssh_pull', 'telnet_pull', 'a10_system'] : ['ssh_pull', 'telnet_pull'], true) ||
                        ! $policy->schedule_time ||
                        ! $association->credential?->is_active ||
                        $association->credential->device_id !== $association->device_id ||
                        $association->credential->type !== $policy->credentialType() ||
                        ($policy->method === 'telnet_pull' && ($policy->artifact_mode !== 'config' ||
                            $association->device->platform !== 'olt' ||
                            mb_strtolower(trim($association->device->vendor)) !== 'fiberhome' ||
                            (($policy->fiberhome_transfer ?? 'terminal') === 'ftp' &&
                                (! $association->device->ftpAccount?->is_active ||
                                    $association->device->ftpAccount?->purpose !== 'backup' ||
                                    ! $association->device->ftpAccount?->provisioned_at ||
                                    $association->device->ftpAccount?->sync_error !== null ||
                                    $association->device->ftpAccount?->deletion_mode)))) ||
                        ($policy->method === 'a10_system' && ($policy->artifact_mode !== 'binary' ||
                            $association->device->platform !== 'network' ||
                            ! in_array($association->device->a10_transfer_interface, ['management', 'data'], true) ||
                            mb_strtolower(trim($association->device->vendor)) !== 'a10 networks'))) {
                        continue;
                    }

                    $time = substr($policy->schedule_time, 0, 5);
                    foreach ([$localNow, $localNow->subDay()] as $localDate) {
                        if ($policy->schedule_type === 'weekly' && $policy->schedule_weekday !== $localDate->dayOfWeekIso) {
                            continue;
                        }
                        if ($policy->schedule_type === 'every_15_days') {
                            if (! $policy->schedule_start_date) {
                                continue;
                            }
                            $start = CarbonImmutable::parse($policy->schedule_start_date, $localNow->timezone)->startOfDay();
                            if ($localDate->startOfDay()->lt($start) || $start->diff($localDate->startOfDay())->days % 15 !== 0) {
                                continue;
                            }
                        }
                        $dateTime = $localDate->format('Y-m-d').' '.$time;
                        $occurrence = CarbonImmutable::parse($dateTime, $localNow->timezone);
                        // A local time skipped by a DST jump is not a valid occurrence.
                        if ($occurrence->format('Y-m-d H:i') !== $dateTime) {
                            continue;
                        }
                        $delay = $occurrence->diffInSeconds($localNow, false);
                        if ($delay < 0 || $delay >= $grace * 60) {
                            continue;
                        }

                        // Best-effort per-device busy guard (see BackupExecution::LIVE_STATUSES):
                        // a manual/scheduled run already in flight for this device blocks a
                        // new scheduled occurrence rather than piling up a concurrent one.
                        $busy = BackupExecution::query()->where('device_id', $association->device_id)
                            ->whereIn('status', BackupExecution::LIVE_STATUSES)->exists();
                        if ($busy) {
                            continue;
                        }

                        $created += DB::table('backup_executions')->insertOrIgnore([
                            'device_backup_policy_id' => $association->id,
                            'backup_policy_id' => $association->backup_policy_id,
                            'device_id' => $association->device_id,
                            'credential_id' => $association->credential_id,
                            'origin' => 'scheduler', 'status' => 'queued', 'attempt' => 1,
                            'scheduled_for' => $occurrence->utc()->format('Y-m-d H:i:s'),
                            'created_at' => $nowUtc->format('Y-m-d H:i:s'),
                            'updated_at' => $nowUtc->format('Y-m-d H:i:s'),
                        ]);
                    }
                }
            });

        return $created;
    }
}
