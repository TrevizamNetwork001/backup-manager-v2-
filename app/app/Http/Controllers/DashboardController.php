<?php

namespace App\Http\Controllers;

use App\Models\BackupArtifact;
use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Device;
use App\Models\FtpAccount;
use App\Models\Site;
use App\Services\DeviceBackupHealth;
use App\Services\InstanceTimezone;
use App\Services\ZteBackupBundle;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, InstanceTimezone $timezone, DeviceBackupHealth $backupHealth): View
    {
        $this->authorize('dashboard.view');

        $localNow = $timezone->localNow();
        $instanceTimezone = $timezone->get();
        $since = $localNow->subDay()->utc();
        $chartFilters = $request->validate([
            'period' => ['nullable', Rule::in(['7d', '14d', '30d', 'custom'])],
            'start_date' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $period = $chartFilters['period'] ?? '7d';
        $chartEnd = $period === 'custom'
            ? CarbonImmutable::parse($chartFilters['end_date'], $instanceTimezone)->startOfDay()
            : $localNow->startOfDay();
        $chartStart = $period === 'custom'
            ? CarbonImmutable::parse($chartFilters['start_date'], $instanceTimezone)->startOfDay()
            : $chartEnd->subDays((int) $period - 1);
        $chartDayCount = (int) $chartStart->diffInDays($chartEnd) + 1;
        if ($chartDayCount > 31) {
            throw ValidationException::withMessages(['end_date' => 'Selecione um período de até 31 dias.']);
        }
        $chartLabel = $period === 'custom'
            ? $chartStart->format('d/m/Y').' a '.$chartEnd->format('d/m/Y')
            : 'Últimos '.(int) $period.' dias';
        $days = collect(range(0, $chartDayCount - 1))->map(function ($offset) use ($chartStart) {
            $date = $chartStart->addDays($offset);
            $executions = BackupExecution::query()
                ->whereBetween('created_at', [$date->startOfDay()->utc(), $date->endOfDay()->utc()])
                ->get(['status']);

            return [
                'label' => $date->format('d/m'),
                'success' => $executions->where('status', 'succeeded')->count(),
                'failure' => $executions->whereIn('status', ['failed', 'timed_out'])->count(),
                'other' => $executions->whereNotIn('status', ['succeeded', 'failed', 'timed_out'])->count(),
            ];
        });
        $activeDevices = Device::query()->where('is_active', true)->count();
        $inactiveDevices = Device::query()->where('is_active', false)->count();
        $failedBackupDevices = $backupHealth->failedDeviceCount();
        $overdueBackups = collect($backupHealth->rows())
            ->filter(fn (array $row) => in_array($row['reason'], [
                'backup_delayed', 'backup_stale', 'ftp_backup_delayed', 'ftp_backup_stale',
            ], true))
            ->sortByDesc(fn (array $row) => $row['status'] === 'critical')
            ->values();
        $activeWithoutFailure = max(0, $activeDevices - $failedBackupDevices);
        $deviceTotal = $activeDevices + $inactiveDevices;
        $activeWithoutFailurePercent = $deviceTotal > 0 ? $activeWithoutFailure / $deviceTotal * 100 : 0;
        $failedDevicePercent = $deviceTotal > 0 ? $failedBackupDevices / $deviceTotal * 100 : 0;
        $ftpAccounts = Schema::hasTable('ftp_accounts') ? FtpAccount::query() : null;
        $recentReceipts = Schema::hasTable('ftp_received_files')
            ? DB::table('ftp_received_files')->join('ftp_accounts', 'ftp_accounts.id', '=', 'ftp_received_files.ftp_account_id')
                ->leftJoin('devices', 'devices.id', '=', 'ftp_accounts.device_id')
                ->whereRaw("CASE WHEN ftp_received_files.status = 'quarantined'
                    AND ftp_received_files.error_code = 'invalid_file'
                    AND LOWER(ftp_received_files.original_filename) = ?
                    AND ftp_accounts.purpose = 'backup'
                    AND devices.platform = 'olt'
                    AND LOWER(COALESCE(devices.vendor, '')) = 'zte'
                    THEN 0 ELSE 1 END = 1", [ZteBackupBundle::AUXILIARY_PATCH_OAM_FILENAME])
                ->orderByDesc('ftp_received_files.received_at')->limit(5)
                ->get(['ftp_received_files.received_at', 'ftp_received_files.original_filename', 'ftp_received_files.relative_path',
                    'ftp_received_files.size_bytes', 'ftp_received_files.status', 'ftp_accounts.username',
                    'ftp_accounts.id as account_id', 'devices.vendor', 'devices.platform'])
            : collect();

        return view('dashboard', [
            'localNow' => $localNow,
            'timezone' => $timezone,
            'instanceTimezone' => $instanceTimezone,
            'siteCount' => Site::count(),
            'deviceCount' => Device::count(),
            'policyCount' => BackupPolicy::count(),
            'executionCount' => BackupExecution::count(),
            'successCount' => BackupExecution::query()->where('status', 'succeeded')->where('created_at', '>=', $since)->count(),
            'failureCount' => BackupExecution::query()->whereIn('status', ['failed', 'timed_out'])->where('created_at', '>=', $since)->count(),
            'artifactCount' => BackupArtifact::count(),
            'activeDevices' => $activeDevices,
            'inactiveDevices' => $inactiveDevices,
            'failedBackupDevices' => $failedBackupDevices,
            'overdueBackups' => $overdueBackups->take(5),
            'overdueBackupsCount' => $overdueBackups->count(),
            'activeWithoutFailure' => $activeWithoutFailure,
            'activeWithoutFailurePercent' => (int) round($activeWithoutFailurePercent),
            'failedDevicePercent' => (int) round($failedDevicePercent),
            'inactiveDevicePercent' => $deviceTotal > 0 ? (int) round(100 - $activeWithoutFailurePercent - $failedDevicePercent) : 0,
            'ringHealthyPercent' => $activeWithoutFailurePercent,
            'ringFailedEndPercent' => $activeWithoutFailurePercent + $failedDevicePercent,
            'days' => $days,
            'period' => $period,
            'chartStart' => $chartStart,
            'chartEnd' => $chartEnd,
            'chartLabel' => $chartLabel,
            'chartMax' => max(1, $days->max(fn ($day) => array_sum(array_slice($day, 1))) ?? 1),
            'recentExecutions' => BackupExecution::query()->with('device:id,name')->latest()->limit(5)->get(),
            'ftpCount' => $ftpAccounts ? (clone $ftpAccounts)->count() : 0,
            'activeFtpCount' => $ftpAccounts ? (clone $ftpAccounts)->where('is_active', true)->count() : 0,
            'inactiveFtpCount' => $ftpAccounts ? (clone $ftpAccounts)->where('is_active', false)->count() : 0,
            'fileServerCount' => $ftpAccounts ? (clone $ftpAccounts)->where('purpose', 'file_server')->count() : 0,
            'backupFtpCount' => $ftpAccounts ? (clone $ftpAccounts)->where('purpose', 'backup')->count() : 0,
            'recentReceipts' => $recentReceipts,
        ]);
    }
}
