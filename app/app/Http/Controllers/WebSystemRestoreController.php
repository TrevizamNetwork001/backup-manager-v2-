<?php

namespace App\Http\Controllers;

use App\Services\AuditEvents;
use App\Services\WebSystemRestore;
use App\Support\Rbac;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

class WebSystemRestoreController extends Controller
{
    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole(Rbac::ROLE_ADMIN) && $request->isSecure(), 403);
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('settings.edit').'#system-restore');
    }

    public function upload(Request $request, WebSystemRestore $restore, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate([
            'archive' => ['required', 'file', 'max:8192'],
            'recovery_key' => ['required', 'string', 'regex:/\Abase64:[A-Za-z0-9+\/]{43}=\z/D'],
        ]);
        try {
            $staged = $restore->stage($data['archive'], $data['recovery_key']);
        } catch (Throwable) {
            throw ValidationException::withMessages(['archive' => 'Arquivo ou APP_KEY inválidos. Confira a cópia e tente novamente.']);
        }
        $audit->record('system.restore_staged', 'system_restore', $staged['id'], 'Restauração do sistema', 'success',
            ['size_bytes' => $staged['size']], $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Arquivo e APP_KEY validados. Confira os dados abaixo antes de restaurar.');
    }

    public function restore(Request $request, WebSystemRestore $restore, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        $data = $request->validate([
            'stage_id' => ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/D'],
            'current_password' => ['required', 'string'],
            'confirmation' => ['required', 'in:RESTAURAR'],
        ]);
        if (! Hash::check($data['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Senha atual incorreta.']);
        }
        $audit->record('system.restore_requested', 'system_restore', $data['stage_id'], 'Restauração do sistema', 'success', [],
            $request->user()->id, $request->ip());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        try {
            $restore->restore($data['stage_id']);
        } catch (Throwable $error) {
            $message = $error->getMessage() === 'restore_version_mismatch'
                ? 'A cópia usa outra estrutura de banco. Instale a versão correspondente antes de restaurar.'
                : ($error->getMessage() === 'restore_rollback_failed'
                    ? 'A recuperação automática do banco anterior falhou. Intervenção manual é necessária antes de usar o sistema.'
                    : 'A restauração falhou. Os dados anteriores foram preservados ou recuperados. Confira o diagnóstico antes de tentar novamente.');

            return redirect()->route('login')->with('warning', $message);
        }

        return redirect()->route('login')->with('success', 'Dados restaurados. Entre com um usuário da cópia recuperada.');
    }

    public function cancel(Request $request, WebSystemRestore $restore, AuditEvents $audit): RedirectResponse
    {
        $this->requireAdmin($request);
        $restore->cancel();
        $audit->record('system.restore_cancelled', 'system_restore', null, 'Restauração do sistema', 'success', [],
            $request->user()->id, $request->ip());

        return $this->back()->with('success', 'Arquivo de restauração descartado.');
    }
}
