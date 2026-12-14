<?php

namespace App\Http\Controllers;

use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Device;
use App\Models\DeviceBackupPolicy;
use App\Services\EngineJobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BackupExecutionController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('backup_executions.view');
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(BackupExecution::STATUSES)],
            'origin' => ['nullable', Rule::in(BackupExecution::ORIGINS)],
            'device_id' => ['nullable', 'integer', 'exists:devices,id'],
        ]);
        $executions = BackupExecution::query()
            ->with(['device:id,name', 'backupPolicy:id,name,method'])
            ->when($filters['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($filters['origin'] ?? null, fn ($query, $value) => $query->where('origin', $value))
            ->when($filters['device_id'] ?? null, fn ($query, $value) => $query->where('device_id', $value))
            ->latest('id')->paginate(20)->withQueryString();
        $devices = Device::query()->orderBy('name')->get(['id', 'name']);

        return view('backup-executions.index', compact('executions', 'devices', 'filters'));
    }

    public function show(BackupExecution $backupExecution): View
    {
        $this->authorize('backup_executions.view');
        $backupExecution->load([
            'device:id,name,management_ip,vendor,platform,model,site_id', 'device.site:id,name', 'backupPolicy:id,name,method',
            'credential:id,name,type,username', 'artifact',
        ]);
        $contentAnalysis = null;
        if ($backupExecution->backupPolicy->method === 'ftp_push' && Schema::hasTable('audit_events')) {
            $event = DB::table('audit_events')->where('action', 'backup.content_analyzed')
                ->where('resource_type', 'backup_execution')->where('resource_id', (string) $backupExecution->id)
                ->orderByDesc('id')->first();
            $contentAnalysis = $event ? json_decode($event->metadata, true) : null;
        }

        return view('backup-executions.show', compact('backupExecution', 'contentAnalysis'));
    }

    public function status(BackupExecution $backupExecution): JsonResponse
    {
        $this->authorize('backup_executions.view');

        return response()->json(['status' => $backupExecution->status])
            ->header('Cache-Control', 'no-store, private');
    }

    public function storeManual(Request $request, BackupPolicy $backupPolicy, DeviceBackupPolicy $association): RedirectResponse
    {
        $this->authorize('backup_executions.run');
        abort_unless($association->backup_policy_id === $backupPolicy->id, 404);
        $runNow = $request->boolean('run_now') && in_array($backupPolicy->method, ['ssh_pull', 'telnet_pull'], true);
        $execution = DB::transaction(function () use ($association, $runNow): BackupExecution {
            $execution = BackupExecution::createManual($association);
            if ($runNow) {
                $execution->transitionTo('queued');
            }

            return $execution;
        });

        return redirect()->route('backup-executions.show', $execution)
            ->with('success', $runNow ? 'Teste de backup iniciado. Acompanhe o resultado nesta página.' : 'Execução manual criada. Nenhum backup foi iniciado.');
    }

    public function runA10(BackupPolicy $backupPolicy, DeviceBackupPolicy $association): RedirectResponse
    {
        $this->authorize('backup_executions.run');
        abort_unless($association->backup_policy_id === $backupPolicy->id && $association->archived_at === null &&
            $backupPolicy->method === 'a10_system' && config('backup.a10_enabled'), 404);

        $execution = DB::transaction(function () use ($association): BackupExecution {
            $execution = BackupExecution::createManual($association);
            $execution->transitionTo('queued');

            return $execution;
        });

        return redirect()->route('backup-executions.show', $execution)
            ->with('success', 'Backup A10 iniciado. O arquivo será enviado por SFTP e aparecerá aqui após a validação.')
            ->with('success_persistent', true);
    }

    public function queue(BackupExecution $backupExecution): RedirectResponse
    {
        $this->authorize('backup_executions.run');
        $backupExecution->transitionTo('queued');

        return redirect()->route('backup-executions.show', $backupExecution)
            ->with('success', 'Execução adicionada à fila. O backup começará automaticamente quando houver disponibilidade para processamento.')
            ->with('success_persistent', true);
    }

    public function cancel(BackupExecution $backupExecution, EngineJobService $engine): RedirectResponse
    {
        $this->authorize('backup_executions.run');
        $engine->requestCancel($backupExecution->id, auth()->id());
        $message = $backupExecution->fresh()->status === 'cancelled'
            ? 'Execução cancelada.'
            : 'Cancelamento solicitado. A execução será interrompida pelo engine em andamento.';

        return redirect()->route('backup-executions.show', $backupExecution)->with('success', $message);
    }
}
