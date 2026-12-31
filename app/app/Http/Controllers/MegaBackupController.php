<?php

namespace App\Http\Controllers;

use App\Services\AuditEvents;
use App\Services\MegaBridgeClient;
use App\Services\MegaCloudBackup;
use App\Support\Rbac;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class MegaBackupController extends Controller
{
    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole(Rbac::ROLE_ADMIN), 403);
        abort_unless($request->isSecure(), 403);
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('settings.edit').'#mega-backup');
    }

    public function update(Request $request, MegaCloudBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        abort_unless($backup->available(), 503);
        $data = $request->validate([
            'folder' => ['required', 'string', 'max:80', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/D'],
            'scheduled_time' => ['sometimes', 'required', 'regex:/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/D'],
            'retention_days' => ['required', 'integer', 'between:1,3650'],
            'retention_count' => ['required', 'integer', 'between:1,1000'],
        ]);
        if ($request->boolean('enabled') && strtolower((string) ($backup->connection()['email'] ?? ''))
            !== $backup->settings()?->account_email) {
            throw ValidationException::withMessages(['mega' => 'Conecte a conta MEGA antes de ativar o envio.']);
        }
        DB::table('mega_backup_settings')->where('id', 1)->update([
            'folder' => $data['folder'], 'enabled' => $request->boolean('enabled'),
            'copy_devices' => $request->boolean('copy_devices'), 'copy_system' => $request->boolean('copy_system'),
            'scheduled_time' => $data['scheduled_time'] ?? $backup->settings()->scheduled_time,
            'retention_days' => $data['retention_days'],
            'retention_count' => $data['retention_count'], 'retention_enabled' => $request->boolean('retention_enabled'),
            'updated_at' => now(),
        ]);
        $audit->record('mega.settings_changed', 'mega_backup_settings', '1', 'Backup MEGA', 'success',
            ['enabled' => $request->boolean('enabled'), 'copy_devices' => $request->boolean('copy_devices'),
                'copy_system' => $request->boolean('copy_system'), 'retention_enabled' => $request->boolean('retention_enabled')],
            $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Configuração do MEGA salva.');
    }

    public function connect(Request $request, MegaCloudBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        set_time_limit(165);
        abort_unless($backup->available(), 503);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:255'], 'mfa' => ['nullable', 'digits:6'],
        ]);
        try {
            $email = $backup->connect($data['email'], $data['password'], $data['mfa'] ?? null);
        } catch (Throwable $error) {
            return $this->back()->with('warning', MegaCloudBackup::ERRORS[$error->getMessage()] ?? 'Não foi possível conectar ao MEGA.');
        }
        $audit->record('mega.connected', 'mega_backup_settings', '1', 'MEGA', 'success',
            ['email' => $email], $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Conta MEGA conectada. A sessão ficará protegida nesta instalação.');
    }

    public function disconnect(Request $request, MegaCloudBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        try {
            $backup->disconnect();
        } catch (Throwable) {
            return $this->back()->with('warning', 'Não foi possível encerrar a sessão MEGA. Tente novamente.');
        }
        $audit->record('mega.disconnected', 'mega_backup_settings', '1', 'MEGA', 'success', [],
            $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Conta MEGA desconectada. Os arquivos já enviados permanecem na conta.');
    }

    public function test(Request $request, MegaCloudBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        try {
            $usage = $backup->usage();
        } catch (Throwable) {
            return $this->back()->with('warning', 'O teste de conexão MEGA falhou. Confira a sessão e tente novamente.');
        }
        $audit->record('mega.connection_tested', 'mega_backup_settings', '1', 'MEGA', 'success', [],
            $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Conexão MEGA testada com sucesso.')
            ->with('mega_usage', $usage);
    }

    public function progress(Request $request, MegaCloudBackup $backup): JsonResponse
    {
        $this->requireAdmin($request);
        abort_unless($backup->available(), 503);
        $progress = $backup->progress();
        $quota = null;
        $account = $backup->settings()?->account_email;
        if ($account) {
            try {
                $quota = Cache::remember('mega-quota-'.sha1($account), 60, fn (): ?array => $backup->usageMetrics());
            } catch (Throwable) {
                // Progress remains available when MEGA cannot report quota.
            }
        }

        return response()->json(['progress' => $progress, 'quota' => $quota])
            ->header('Cache-Control', 'private, no-store');
    }

    public function run(Request $request, MegaCloudBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        $settings = $backup->settings();
        if (! $settings?->enabled || ! $settings->copy_system) {
            throw ValidationException::withMessages(['mega' => 'Ative a cópia do sistema no MEGA antes de solicitar um envio.']);
        }
        DB::table('mega_backup_settings')->where('id', 1)->update(['run_requested_at' => now(), 'updated_at' => now()]);
        $audit->record('mega.run_requested', 'mega_backup_settings', '1', 'MEGA', 'success', [],
            $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Envio solicitado. A fila será processada pelo agendador.');
    }

    public function retry(Request $request, int $copy, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        $account = DB::table('mega_backup_settings')->where('id', 1)->value('account_email');
        $record = DB::table('mega_backup_copies')->where('id', $copy)->where('account_email', $account)->first(['kind', 'file_name']);
        $extension = $record?->kind === 'system' ? '.bmdb'
            : (str_ends_with((string) $record?->file_name, '.gz.bmenc') ? '.gz.bmenc' : '.bmenc');
        $updated = DB::table('mega_backup_copies')->where('id', $copy)->where('account_email', $account)->where('status', 'failed')
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(), 'error_code' => null,
                'file_name' => 'retry-'.$copy.'-'.bin2hex(random_bytes(8)).$extension,
                'updated_at' => now()]);
        abort_unless($updated === 1, 404);
        $audit->record('mega.copy_retried', 'mega_backup_copies', (string) $copy, 'Cópia MEGA', 'success', [],
            $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Nova tentativa agendada.');
    }

    public function retryFailed(Request $request, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        $account = DB::table('mega_backup_settings')->where('id', 1)->value('account_email');
        abort_unless($account, 409);
        $copies = DB::table('mega_backup_copies')->where('account_email', $account)
            ->where('status', 'failed')->orderBy('id')->limit(100)->get(['id', 'kind', 'file_name']);
        foreach ($copies as $copy) {
            $extension = $copy->kind === 'system' ? '.bmdb'
                : (str_ends_with($copy->file_name, '.gz.bmenc') ? '.gz.bmenc' : '.bmenc');
            DB::table('mega_backup_copies')->where('id', $copy->id)->where('status', 'failed')->update([
                'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now(), 'error_code' => null,
                'file_name' => 'retry-'.$copy->id.'-'.bin2hex(random_bytes(8)).$extension,
                'updated_at' => now(),
            ]);
        }
        $audit->record('mega.failed_copies_retried', 'mega_backup_copies', null, 'Cópias MEGA', 'success',
            ['count' => $copies->count()], $request->user()->id, $request->ip());

        return $this->back()->with('success', $copies->isEmpty()
            ? 'Nenhuma cópia com falha para tentar novamente.'
            : $copies->count().' cópia(s) colocada(s) novamente na fila.');
    }

    public function download(Request $request, int $copy, MegaBridgeClient $bridge, AuditEvents $audit): BinaryFileResponse
    {
        $this->requireAdmin($request);
        set_time_limit(165);
        $account = DB::table('mega_backup_settings')->where('id', 1)->value('account_email');
        $record = DB::table('mega_backup_copies')->where('id', $copy)
            ->where('account_email', $account)->where('status', 'verified')->first();
        abort_unless($record && $record->remote_path && $record->sha256 && $record->size_bytes, 404);
        $name = 'restore-'.$copy.'-'.bin2hex(random_bytes(8)).($record->kind === 'system' ? '.bmdb' : '.bmenc');
        try {
            $bridge->call([
                'action' => 'download', 'remote_path' => $record->remote_path,
                'local_name' => $name, 'sha256' => $record->sha256, 'size' => (int) $record->size_bytes,
            ], 160);
        } catch (Throwable) {
            throw ValidationException::withMessages(['mega' => 'Não foi possível baixar e verificar esta cópia.']);
        }
        $audit->record('mega.copy_downloaded', 'mega_backup_copies', (string) $copy, 'Cópia MEGA', 'success', [],
            $request->user()->id, $request->ip());

        return response()->download(rtrim((string) config('backup.mega_stage'), '/').'/'.$name, $record->file_name, [
            'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
