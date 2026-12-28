<?php

namespace App\Http\Controllers;

use App\Models\BackupExecution;
use App\Models\BackupPolicy;
use App\Models\Credential;
use App\Models\Device;
use App\Models\Site;
use App\Services\DeviceBackupHealth;
use App\Services\DeviceModelCatalog;
use App\Services\DevicePurgeService;
use App\Services\FtpAccountDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function index(Request $request, DeviceBackupHealth $backupHealth, DeviceModelCatalog $catalogService): View
    {
        $this->authorize('devices.view');
        $purgeStatus = null;
        $purging = $request->query('purging');
        if (is_string($purging) && ctype_digit($purging) && (int) $purging > 0) {
            $purgeDeviceId = (int) $purging;
            $pendingPurge = DB::table('device_purge_requests')->where('device_id', $purgeDeviceId)->first();
            if ($pendingPurge) {
                $purgeStatus = ['state' => 'pending', 'device_id' => $purgeDeviceId,
                    'name' => Device::query()->whereKey($purgeDeviceId)->value('name'), 'error' => $pendingPurge->error];
            } else {
                $completedPurge = DB::table('audit_events')->where('action', 'device.purged')
                    ->where('resource_type', 'device')->where('resource_id', (string) $purgeDeviceId)
                    ->latest('id')->first();
                if ($completedPurge) {
                    $purgeStatus = ['state' => 'completed', 'device_id' => $purgeDeviceId,
                        'name' => $completedPurge->resource_label, 'error' => null];
                }
            }
        }
        $devices = Device::query()
            ->with(['site', 'ftpAccount', 'deviceBackupPolicies' => fn ($query) => $query
                ->with(['backupPolicy:id,name,method,is_active', 'credential:id,name,type,is_active'])
                ->withCount('backupExecutions')])
            ->orderBy('name')
            ->paginate(20);
        $healthByDevice = collect($backupHealth->rows())
            ->whereIn('device_id', $devices->pluck('id')->all())
            ->keyBy('device_id');
        $liveExecutionsByDevice = BackupExecution::query()
            ->whereIn('device_id', $devices->pluck('id')->all())
            ->whereIn('status', BackupExecution::LIVE_STATUSES)
            ->latest('id')->get(['id', 'device_id', 'status'])->keyBy('device_id');
        $sites = Site::query()->where('is_active', true)->orderBy('name')->get();

        $policies = BackupPolicy::query()->where('is_active', true)->whereNull('archived_at')->orderBy('name')->get();
        $cliCredentialsByDevice = Credential::query()
            ->whereIn('device_id', $devices->pluck('id'))
            ->whereIn('type', ['ssh', 'telnet'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'device_id', 'name', 'username', 'type'])
            ->groupBy('device_id');
        $modelCatalog = $catalogService->forForm();

        return view('devices.index', compact('devices', 'healthByDevice', 'liveExecutionsByDevice', 'sites', 'policies', 'cliCredentialsByDevice', 'modelCatalog', 'purgeStatus'));
    }

    public function create(DeviceModelCatalog $modelCatalog): View
    {
        $this->authorize('devices.manage');
        $sites = Site::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('devices.create', ['sites' => $sites, 'modelCatalog' => $modelCatalog->forForm()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('devices.manage');
        $this->normalize($request);

        $validated = $request->validate([
            'site_id' => [
                'required',
                Rule::exists('sites', 'id')->where(
                    fn ($query) => $query->where('is_active', true)
                ),
            ],
            'name' => ['required', 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'management_ip' => ['required', 'ip', 'max:45', 'unique:devices,management_ip'],
            'vendor' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
            'platform' => ['required', Rule::in(['network', 'olt'])],
            'device_kind' => ['nullable', Rule::in(['router', 'switch', 'firewall', 'olt', 'network'])],
            'device_function' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:255'],
            'os_version' => ['nullable', 'string', 'max:255'],
            'a10_transfer_interface' => ['nullable', Rule::in(['management', 'data'])],
            'expected_ftp_interval_hours' => ['nullable', 'integer', 'between:1,720'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ]);

        if (! Schema::hasColumn('devices', 'platform')) {
            if ($validated['platform'] !== 'network') {
                throw ValidationException::withMessages(['platform' => 'Atualização do banco pendente.']);
            }
            unset($validated['platform']);
        }
        $this->validateA10Interface($validated);
        if (Device::pushesOnlyOnConfigChange($validated['vendor'], $validated['platform'] ?? null)) {
            $validated['expected_ftp_interval_hours'] = null; // silence is normal for change-driven push
        }
        DB::transaction(function () use ($validated): void {
            $this->ensureNameAvailable($validated['name']);
            Device::create($validated);
        });

        return redirect()
            ->route('devices.index')
            ->with('success', 'Equipamento cadastrado com sucesso.');
    }

    public function edit(Device $device, DeviceModelCatalog $modelCatalog): View
    {
        $this->authorize('devices.manage');
        $sites = Site::query()
            ->where(function ($query) use ($device) {
                $query
                    ->where('is_active', true)
                    ->orWhere('id', $device->site_id);
            })
            ->orderBy('name')
            ->get();

        return view('devices.edit', ['device' => $device, 'sites' => $sites, 'modelCatalog' => $modelCatalog->forForm()]);
    }

    public function update(Request $request, Device $device): RedirectResponse
    {
        $this->authorize('devices.manage');
        abort_if(Schema::hasTable('device_purge_requests') && DB::table('device_purge_requests')->where('device_id', $device->id)->exists(), 409,
            'Este equipamento está em exclusão.');
        $this->normalize($request);

        $validated = $request->validate([
            'site_id' => ['required', 'exists:sites,id'],
            'name' => ['required', 'string', 'max:255'],
            'hostname' => ['nullable', 'string', 'max:255'],
            'management_ip' => [
                'required',
                'ip',
                'max:45',
                Rule::unique('devices', 'management_ip')->ignore($device->id),
            ],
            'vendor' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
            'platform' => ['required', Rule::in(['network', 'olt'])],
            'device_kind' => ['nullable', Rule::in(['router', 'switch', 'firewall', 'olt', 'network'])],
            'device_function' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:255'],
            'os_version' => ['nullable', 'string', 'max:255'],
            'a10_transfer_interface' => ['nullable', Rule::in(['management', 'data'])],
            'expected_ftp_interval_hours' => ['nullable', 'integer', 'between:1,720'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ]);

        if (! Schema::hasColumn('devices', 'platform')) {
            if ($validated['platform'] !== 'network') {
                throw ValidationException::withMessages(['platform' => 'Atualização do banco pendente.']);
            }
            unset($validated['platform']);
        }
        $this->validateA10Interface($validated);
        if (Device::pushesOnlyOnConfigChange($validated['vendor'], $validated['platform'] ?? null)) {
            $validated['expected_ftp_interval_hours'] = null; // silence is normal for change-driven push
        }
        DB::transaction(function () use ($device, $validated) {
            $locked = Device::query()->lockForUpdate()->findOrFail($device->id);
            $this->ensureNameAvailable($validated['name'], $locked->id);
            $classificationChanged = $locked->vendor !== $validated['vendor'] ||
                ($locked->platform ?? 'network') !== ($validated['platform'] ?? 'network');
            if ($classificationChanged && (
                $locked->deviceBackupPolicies()->exists() ||
                BackupExecution::query()->where('device_id', $locked->id)->exists() ||
                (Schema::hasTable('ftp_accounts') && $locked->ftpAccount()->exists()) ||
                $locked->oltFtpIntegration()->exists()
            )) {
                throw ValidationException::withMessages([
                    'vendor' => 'Fabricante e tipo não podem mudar enquanto houver políticas, execuções ou integração FTP vinculadas. Cadastre o equipamento como um novo registro para preservar o histórico.',
                    'platform' => 'Fabricante e tipo não podem mudar enquanto houver políticas, execuções ou integração FTP vinculadas. Cadastre o equipamento como um novo registro para preservar o histórico.',
                ]);
            }
            if ($locked->management_ip !== $validated['management_ip']) {
                $locked->ssh_observed_algorithm = null;
                $locked->ssh_observed_fingerprint = null;
                $locked->ssh_observed_at = null;
            }
            $locked->fill($validated)->save();
        });

        return redirect()
            ->route('devices.index')
            ->with('success', 'Equipamento atualizado com sucesso.');
    }

    public function trustHostKey(Request $request, Device $device): RedirectResponse
    {
        $this->authorize('devices.manage');
        $returnCredential = null;
        if ($request->input('return_to') === 'credential_test') {
            $validated = $request->validate(['credential_id' => ['required', 'integer', 'exists:credentials,id']]);
            $returnCredential = Credential::query()->where('device_id', $device->id)
                ->where('type', 'ssh')->findOrFail($validated['credential_id']);
        }
        DB::transaction(function () use ($request, $device) {
            $locked = Device::query()->lockForUpdate()->findOrFail($device->id);
            if (! $locked->ssh_observed_algorithm || ! $locked->ssh_observed_fingerprint) {
                throw ValidationException::withMessages(['ssh_host_key' => 'Nenhuma chave SSH observada para confiar.']);
            }
            $locked->ssh_host_key_algorithm = $locked->ssh_observed_algorithm;
            $locked->ssh_host_key_fingerprint = $locked->ssh_observed_fingerprint;
            $locked->ssh_host_key_trusted_at = now();
            $locked->ssh_host_key_trusted_by = $request->user()->id;
            $locked->save();
        });

        if ($request->input('return_to') === 'devices') {
            return redirect()->route('devices.index')->with('success', 'Chave SSH confiada.');
        }
        if ($request->input('return_to') === 'credentials') {
            return redirect()->route('credentials.index')->with('success', 'Chave SSH confiada.');
        }
        if ($returnCredential) {
            return redirect()->route('credentials.edit', ['credential' => $returnCredential, 'ssh_test' => 1])
                ->with('success', 'Chave SSH confiada. Faça agora o teste da conexão SSH.');
        }

        return redirect()->route('devices.edit', $device)->with('success', 'Chave SSH confiada.');
    }

    public function destroy(Device $device): RedirectResponse
    {
        $this->authorize('devices.delete');
        abort_if(Schema::hasTable('device_purge_requests') && DB::table('device_purge_requests')->where('device_id', $device->id)->exists(), 409,
            'Este equipamento está em exclusão.');
        if ($device->deviceBackupPolicies()->exists()) {
            return redirect()->route('devices.index')
                ->with('warning', 'Remova as políticas associadas antes de remover este equipamento.');
        }

        if ($device->credentials()->exists() || (Schema::hasTable('ftp_accounts') && $device->ftpAccount()->exists())) {
            return redirect()->route('devices.index')
                ->with('warning', 'Remova as credenciais antes de remover este equipamento.');
        }

        $device->delete();

        return redirect()
            ->route('devices.index')
            ->with('success', 'Equipamento removido com sucesso.');
    }

    public function purgePreview(Device $device, DevicePurgeService $purge): View
    {
        $this->authorize('devices.delete');
        abort_unless(Schema::hasTable('device_purge_requests'), 503, 'Atualização do banco pendente.');
        if ($device->ftpAccount()->exists()) {
            $this->authorize('ftp.delete');
        }

        $ftpPreview = null;
        if ($device->ftpAccount) {
            $ftp = app(FtpAccountDeletionService::class);
            $ftp->requestInspection($device->ftpAccount);
            $ftpPreview = $ftp->preview($device->ftpAccount);
        }

        return view('devices.purge', ['device' => $device, 'impact' => $purge->preview($device), 'ftpPreview' => $ftpPreview]);
    }

    public function purge(Request $request, Device $device, DevicePurgeService $purge): RedirectResponse
    {
        $this->authorize('devices.delete');
        abort_unless(Schema::hasTable('device_purge_requests'), 503, 'Atualização do banco pendente.');
        if ($device->ftpAccount()->exists()) {
            $this->authorize('ftp.delete');
        }
        $data = $request->validate([
            'confirmation' => ['required', 'string'],
            'delete_mega_copies' => ['sometimes', 'boolean'],
        ]);
        $hasFtpAccount = $device->ftpAccount()->exists();
        $purge->request($device, $data['confirmation'], $request->user()->id, $request->ip(),
            (bool) ($data['delete_mega_copies'] ?? false));

        if (Device::query()->whereKey($device->id)->exists() && ! $hasFtpAccount) {
            return redirect()->route('devices.purge.preview', $device)
                ->with('warning', 'Exclusão pendente. Consulte o motivo abaixo; a limpeza será tentada novamente.');
        }

        if ($hasFtpAccount) {
            return redirect()->route('devices.index', ['purging' => $device->id]);
        }

        return redirect()->route('devices.index')->with('success', 'Equipamento e dados vinculados removidos.');
    }

    private function normalize(Request $request): void
    {
        $vendorInput = $request->input('vendor') === '__other__'
            ? $request->input('vendor_other') : $request->input('vendor');
        $request->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name'))),
            'management_ip' => trim((string) $request->input('management_ip')),
            'vendor' => is_string($vendorInput)
                ? Device::normalizeVendor($vendorInput)
                : $vendorInput,
            'platform' => in_array($request->input('device_kind'), ['router', 'switch', 'firewall', 'olt'], true)
                ? ($request->input('device_kind') === 'olt' ? 'olt' : 'network')
                : $request->input('platform', 'network'),
            'device_function' => is_string($request->input('device_function'))
                ? (trim($request->input('device_function')) ?: null)
                : $request->input('device_function'),
            'model' => trim((string) $request->input('model')) ?: null,
            'os_version' => trim((string) $request->input('os_version')) ?: null,
            'a10_transfer_interface' => is_string($vendorInput) &&
                Device::normalizeVendor($vendorInput) === 'A10 Networks'
                ? ($request->input('a10_transfer_interface') ?: null) : null,
            'notes' => trim((string) $request->input('notes')) ?: null,
            'is_active' => $request->boolean('is_active'),
        ]);
        if ($request->exists('hostname')) {
            $request->merge(['hostname' => trim((string) $request->input('hostname')) ?: null]);
        }
    }

    private function validateA10Interface(array &$validated): void
    {
        if (! Schema::hasColumn('devices', 'a10_transfer_interface')) {
            if ($validated['vendor'] === 'A10 Networks') {
                throw ValidationException::withMessages(['a10_transfer_interface' => 'Atualização do banco para A10 pendente.']);
            }
            unset($validated['a10_transfer_interface']);

            return;
        }
        if ($validated['vendor'] === 'A10 Networks' && empty($validated['a10_transfer_interface'])) {
            throw ValidationException::withMessages(['a10_transfer_interface' => 'Escolha a interface de saída do backup A10.']);
        }
    }

    private function ensureNameAvailable(string $name, ?int $exceptDeviceId = null): void
    {
        $normalizedName = mb_strtolower($name);
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$normalizedName]);
        }

        $exists = Device::query()->whereRaw('lower(trim(name)) = ?', [$normalizedName])
            ->when($exceptDeviceId, fn ($query) => $query->where('id', '!=', $exceptDeviceId))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => 'Já existe um equipamento com este nome.']);
        }
    }
}
