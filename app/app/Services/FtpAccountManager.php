<?php

namespace App\Services;

use App\Models\Device;
use App\Models\FtpAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FtpAccountManager
{
    public function __construct(private AuditEvents $auditEvents) {}

    public function create(?Device $device, array $input, int $actorId): array
    {
        $values = $this->credentials($input, $device);

        return DB::transaction(function () use ($device, $values, $actorId) {
            if ($device) {
                $device = Device::query()->lockForUpdate()->findOrFail($device->id);
            }
            if ($values['purpose'] === 'backup' && $device?->isVsolV1600Gt()) {
                throw ValidationException::withMessages(['device_id' => 'A OLT VSOL V1600GT usa backup por SSH; FTP não é suportado.']);
            }
            if ($device && $device->ftpAccount()->exists()) {
                throw ValidationException::withMessages(['device_id' => 'Este equipamento já possui uma conta FTP.']);
            }
            $secret = $values['password'];
            $account = new FtpAccount(['device_id' => $device?->id, 'account_uuid' => (string) Str::uuid(),
                'home_layout' => 'account', 'purpose' => $values['purpose'], 'username' => $values['username'], 'is_active' => true]);
            $account->secret = $secret;
            $account->credential_changed_at = now();
            $account->save();
            if ($device && $values['purpose'] === 'backup' && $device->isBackupFtpEligible()) {
                app(HuaweiFtpBackupPolicy::class)->ensure($device);
            }
            $this->audit($account, $actorId, 'create');

            return [$account, $secret];
        });
    }

    public function rotate(FtpAccount $account, array $input, int $actorId): string
    {
        $alphanumeric = $account->purpose === 'backup' && (
            ($account->device?->platform === 'network' && mb_strtolower(trim($account->device->vendor)) === 'hillstone') ||
            ($account->device?->platform === 'olt' && mb_strtolower(trim($account->device->vendor)) === 'fiberhome'));
        $values = validator($input, [
            'mode' => ['prohibited'],
            'password' => ['required', 'string', 'min:12', 'max:40',
                $alphanumeric ? 'regex:/\A[A-Za-z0-9]+\z/D' : 'regex:/\A[\x21-\x7e]+\z/D', 'confirmed'],
        ], ['password.regex' => $alphanumeric
            ? ($account->device?->platform === 'network' ? 'No Hillstone, a senha FTP aceita apenas letras e números.' : 'Na FiberHome, a senha FTP aceita apenas letras e números.')
            : 'A senha FTP deve conter apenas caracteres ASCII visíveis.'])->validate();
        $secret = $values['password'];
        DB::transaction(function () use ($account, $secret, $actorId) {
            $locked = FtpAccount::query()->lockForUpdate()->findOrFail($account->id);
            if ($locked->deletion_mode) {
                throw ValidationException::withMessages(['account' => 'Conta em exclusão.']);
            }
            if (in_array($locked->mikrotik_setup_status, ['running', 'testing', 'enabling'], true)) {
                throw ValidationException::withMessages(['account' => 'Aguarde a conclusão da integração MikroTik antes de alterar a senha.']);
            }
            $locked->secret = $secret;
            $locked->provisioned_at = null;
            $locked->sync_error = null;
            $locked->credential_changed_at = now();
            if ($locked->mikrotik_setup_status === 'completed') {
                $locked->mikrotik_setup_status = 'failed';
                $locked->mikrotik_setup_error = 'CREDENTIAL_ROTATED';
                $locked->mikrotik_setup_completed_at = null;
            }
            $locked->save();
            $this->audit($locked, $actorId, 'rotate');
        });

        return $secret;
    }

    public function setActive(FtpAccount $account, bool $active, int $actorId): void
    {
        DB::transaction(function () use ($account, $active, $actorId) {
            $locked = FtpAccount::query()->lockForUpdate()->findOrFail($account->id);
            if ($locked->deletion_mode) {
                throw ValidationException::withMessages(['account' => 'Conta em exclusão.']);
            }
            if ($locked->is_active === $active) {
                return;
            }
            if (in_array($locked->mikrotik_setup_status, ['running', 'testing', 'enabling'], true)) {
                throw ValidationException::withMessages(['account' => 'Aguarde a conclusão da integração MikroTik antes de alterar a conta.']);
            }
            $locked->is_active = $active;
            $locked->provisioned_at = null;
            $locked->sync_error = null;
            if (! $active && $locked->mikrotik_setup_status === 'completed') {
                $locked->mikrotik_setup_status = 'failed';
                $locked->mikrotik_setup_error = 'FTP_ACCOUNT_DISABLED';
                $locked->mikrotik_setup_completed_at = null;
            }
            $locked->save();
            $this->audit($locked, $actorId, $active ? 'enable' : 'disable');
        });
    }

    public function generatedPassword(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function credentials(array $input, ?Device $device): array
    {
        $input['purpose'] = $input['purpose'] ?? 'backup';
        $alphanumeric = $input['purpose'] === 'backup' && (
            ($device?->platform === 'network' && mb_strtolower(trim($device->vendor)) === 'hillstone') ||
            ($device?->platform === 'olt' && mb_strtolower(trim($device->vendor)) === 'fiberhome'));
        if (is_string($input['username'] ?? null)) {
            $input['username'] = strtolower(trim($input['username']));
        }
        $values = validator($input, [
            'purpose' => ['required', Rule::in(['backup', 'file_server'])],
            'mode' => ['prohibited'],
            'password_mode' => ['prohibited'],
            'username' => ['required', 'string', 'min:3', 'max:32', 'regex:/\A[a-z][a-z0-9_-]*\z/D', Rule::unique('ftp_accounts', 'username')],
            'password' => ['required', 'string', 'min:12', 'max:40',
                $alphanumeric ? 'regex:/\A[A-Za-z0-9]+\z/D' : 'regex:/\A[\x21-\x7e]+\z/D', 'confirmed'],
        ], [
            'username.regex' => 'O usuário FTP deve começar com uma letra e conter apenas letras sem acento, números, _ ou -.',
            'username.unique' => 'Este usuário FTP já está em uso. Escolha outro nome.',
            'username.min' => 'O usuário FTP deve ter pelo menos 3 caracteres.',
            'username.max' => 'O usuário FTP deve ter no máximo 32 caracteres.',
            'password.regex' => $alphanumeric
                ? ($device?->platform === 'network' ? 'No Hillstone, a senha FTP aceita apenas letras e números.' : 'Na FiberHome, a senha FTP aceita apenas letras e números.')
                : 'A senha FTP deve conter apenas caracteres ASCII visíveis.',
        ])->validate();
        if ($values['purpose'] === 'backup' && ! $device) {
            throw ValidationException::withMessages(['device_id' => 'Equipamento obrigatório para conta de backup.']);
        }
        if ($values['purpose'] === 'file_server' && $device) {
            throw ValidationException::withMessages(['device_id' => 'Servidor de arquivos não usa equipamento nesta fase.']);
        }

        return $values;
    }

    private function audit(FtpAccount $account, int $actorId, string $action): void
    {
        DB::table('ftp_account_audits')->insert([
            'ftp_account_id' => $account->id, 'device_id' => $account->device_id,
            'user_id' => $actorId, 'action' => $action, 'username' => $account->username,
            'created_at' => now(),
        ]);

        if (! Schema::hasTable('audit_events')) {
            return;
        }
        $globalAction = match ($action) {
            'create' => 'ftp.account.create',
            'rotate' => 'ftp.account.password_rotated',
            'enable' => 'ftp.account.enable',
            'disable' => 'ftp.account.disable',
            default => null,
        };
        if ($globalAction === null) {
            return;
        }
        $this->auditEvents->record($globalAction, 'ftp_account', (string) $account->id, $account->username,
            'success', ['device_id' => $account->device_id, 'purpose' => $account->purpose], $actorId, request()?->ip());
    }
}
