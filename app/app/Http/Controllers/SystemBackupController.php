<?php

namespace App\Http\Controllers;

use App\Services\AuditEvents;
use App\Services\OneDriveSystemBackup;
use App\Support\Rbac;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SystemBackupController extends Controller
{
    private function requireAdmin(Request $request): void
    {
        abort_unless(config('backup.onedrive_enabled'), 404);
        abort_unless($request->user()->hasRole(Rbac::ROLE_ADMIN), 403);
    }

    public function update(Request $request, OneDriveSystemBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        abort_unless($request->isSecure(), 403);
        $data = $request->validate([
            'account_type' => ['required', Rule::in(['personal', 'business'])],
            'client_id' => ['required', 'uuid'],
            'client_secret' => ['nullable', 'string', 'max:2048'],
            'scheduled_time' => ['required', 'date_format:H:i'],
        ]);
        $current = $backup->settings();
        $changedApp = $current->account_type !== $data['account_type'] || $current->client_id !== $data['client_id']
            || ! empty($data['client_secret']);
        if (! $current->client_secret && empty($data['client_secret'])) {
            throw ValidationException::withMessages(['client_secret' => 'Informe o segredo da aplicação Microsoft.']);
        }
        if ($request->boolean('enabled') && ($changedApp || ! $current->refresh_token)) {
            throw ValidationException::withMessages(['enabled' => 'Conecte o OneDrive antes de ativar o agendamento.']);
        }
        DB::table('system_backup_settings')->where('id', 1)->update([
            'account_type' => $data['account_type'],
            'client_id' => $data['client_id'],
            'client_secret' => empty($data['client_secret']) ? $current->client_secret : Crypt::encryptString($data['client_secret']),
            'refresh_token' => $changedApp ? null : $current->refresh_token,
            'enabled' => $request->boolean('enabled'),
            'run_requested_at' => $request->boolean('enabled') ? $current->run_requested_at : null,
            'scheduled_time' => $data['scheduled_time'],
            'last_error' => null,
            'updated_at' => now(),
        ]);
        $audit->record('system_backup.settings_changed', 'system_backup_settings', '1', 'Backup do sistema', 'success',
            ['account_type' => $data['account_type'], 'enabled' => $request->boolean('enabled'), 'scheduled_time' => $data['scheduled_time']],
            $request->user()->id, $request->ip());

        return redirect()->to(route('settings.edit').'#system-backup')->with('success', 'Backup do sistema configurado.');
    }

    public function connect(Request $request, OneDriveSystemBackup $backup): RedirectResponse
    {
        $this->requireAdmin($request);
        abort_unless($request->isSecure(), 403);
        $state = bin2hex(random_bytes(32));
        $request->session()->put('system_backup_oauth', ['state' => $state, 'at' => time()]);
        try {
            return redirect()->away($backup->authorizationUrl($state, route('settings.system-backup.callback')));
        } catch (\Throwable) {
            return redirect()->to(route('settings.edit').'#system-backup')->with('warning', 'Configure primeiro o ID e o segredo da aplicação Microsoft.');
        }
    }

    public function callback(Request $request, OneDriveSystemBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        abort_unless($request->isSecure(), 403);
        $pending = $request->session()->pull('system_backup_oauth');
        if (! is_array($pending) || ! is_string($request->query('state'))
            || ! hash_equals($pending['state'] ?? '', $request->query('state'))
            || time() - (int) ($pending['at'] ?? 0) > 600
            || ! is_string($request->query('code')) || $request->query('code') === '') {
            return redirect()->to(route('settings.edit').'#system-backup')->with('warning', 'Autorização OneDrive inválida ou expirada.');
        }
        try {
            $backup->exchangeCode($request->query('code'), route('settings.system-backup.callback'));
        } catch (\Throwable) {
            return redirect()->to(route('settings.edit').'#system-backup')->with('warning', 'A Microsoft não concluiu a autorização. Confira a aplicação e tente novamente.');
        }
        $audit->record('system_backup.onedrive_connected', 'system_backup_settings', '1', 'OneDrive', 'success', [],
            $request->user()->id, $request->ip());

        return redirect()->to(route('settings.edit').'#system-backup')->with('success', 'OneDrive conectado. Ative o agendamento e solicite uma cópia de teste.');
    }

    public function disconnect(Request $request, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        abort_unless($request->isSecure(), 403);
        DB::table('system_backup_settings')->where('id', 1)->update([
            'refresh_token' => null, 'enabled' => false, 'run_requested_at' => null, 'updated_at' => now(),
        ]);
        $audit->record('system_backup.onedrive_disconnected', 'system_backup_settings', '1', 'OneDrive', 'success', [],
            $request->user()->id, $request->ip());

        return redirect()->to(route('settings.edit').'#system-backup')->with('success', 'OneDrive desconectado nesta instância.');
    }

    public function run(Request $request, OneDriveSystemBackup $backup, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        abort_unless($request->isSecure(), 403);
        $settings = $backup->settings();
        if (! $settings->enabled || ! $settings->refresh_token) {
            throw ValidationException::withMessages(['system_backup' => 'Conecte o OneDrive e ative o backup antes de solicitar uma cópia.']);
        }
        DB::table('system_backup_settings')->where('id', 1)->update(['run_requested_at' => now(), 'updated_at' => now()]);
        $audit->record('system_backup.requested', 'system_backup_settings', '1', 'Backup do sistema', 'success', [],
            $request->user()->id, $request->ip());

        return redirect()->to(route('settings.edit').'#system-backup')->with('success', 'Cópia solicitada. O envio começa em até um minuto.');
    }
}
