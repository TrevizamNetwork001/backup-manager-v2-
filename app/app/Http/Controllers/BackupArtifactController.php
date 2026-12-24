<?php

namespace App\Http\Controllers;

use App\Models\BackupArtifact;
use App\Models\Device;
use App\Models\Site;
use App\Services\A10ConfigurationViewer;
use App\Services\ArtifactDeletionService;
use App\Services\ArtifactStorage;
use App\Services\ConfigurationVersions;
use App\Services\HuaweiBackupBundle;
use App\Services\ZteBackupBundle;
use App\Support\DestructiveMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupArtifactController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('backup_artifacts.view');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'period' => ['nullable', 'in:7,30,90,all'],
            'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'vendor' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', 'max:20'],
            'artifact' => ['nullable', 'integer'],
        ]);

        $query = BackupArtifact::query()->where('status', 'available')
            ->with(['device:id,name,management_ip,vendor,platform,model,site_id', 'device.site:id,name',
                'backupPolicy:id,name,method', 'backupExecution:id,origin,received_at']);
        if ($search = trim($filters['search'] ?? '')) {
            $query->where(function ($query) use ($search) {
                $query->where('original_filename', 'like', "%{$search}%")
                    ->orWhereHas('device', function ($device) use ($search) {
                        $device->where('name', 'like', "%{$search}%")
                            ->orWhere('management_ip', 'like', "%{$search}%")
                            ->orWhereHas('site', fn ($site) => $site->where('name', 'like', "%{$search}%"));
                    });
            });
        }
        if (($filters['period'] ?? '30') !== 'all') {
            $query->where('created_at', '>=', now()->subDays((int) ($filters['period'] ?? 30)));
        }
        if (! empty($filters['site_id'])) {
            $query->whereHas('device', fn ($device) => $device->where('site_id', $filters['site_id']));
        }
        if (! empty($filters['vendor'])) {
            $query->whereHas('device', fn ($device) => $device->where('vendor', $filters['vendor']));
        }
        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        $filteredIds = (clone $query)->select('backup_artifacts.id')->toBase();
        $zteCandidates = DB::table('backup_artifacts as artifacts')
            ->join('backup_executions as executions', 'executions.id', '=', 'artifacts.backup_execution_id')
            ->join('devices', 'devices.id', '=', 'artifacts.device_id')
            ->whereIn('artifacts.id', $filteredIds)
            ->whereRaw('LOWER(TRIM(devices.vendor)) = ?', ['zte'])
            ->where('devices.platform', 'olt')->where('executions.origin', 'ftp_received')
            ->whereNotNull('executions.received_at')
            ->whereIn('artifacts.original_filename', ['patch.cfg', 'startrun.dat', 'startrun.sav'])
            ->get(['artifacts.id', 'artifacts.device_id', 'artifacts.original_filename', 'artifacts.size_bytes',
                'executions.ftp_account_id', 'executions.received_at']);
        $zteBundles = app(ZteBackupBundle::class)->listingBundles($zteCandidates);
        $hiddenIds = $zteBundles->flatMap(fn ($bundle) => $bundle['member_ids'])->all();
        if ($hiddenIds !== []) {
            $query->whereNotIn('backup_artifacts.id', $hiddenIds);
        }
        $artifacts = $query->latest('id')->paginate(10)->appends($request->except(['artifact', 'page', 'status']));
        $selectedId = (int) ($filters['artifact'] ?? 0);
        foreach ($zteBundles as $representativeId => $bundle) {
            if (in_array($selectedId, $bundle['member_ids'], true)) {
                $selectedId = $representativeId;
                break;
            }
        }
        $selectedArtifact = $artifacts->getCollection()->firstWhere('id', $selectedId);
        $sites = Site::query()->orderBy('name')->get(['id', 'name']);
        $vendors = Device::query()->whereNotNull('vendor')->distinct()->orderBy('vendor')->pluck('vendor');
        $types = BackupArtifact::query()->distinct()->orderBy('type')->pluck('type');

        return view('backup-artifacts.index', compact('artifacts', 'selectedArtifact', 'sites', 'vendors', 'types', 'filters', 'zteBundles'));
    }

    public function show(BackupArtifact $backupArtifact, ArtifactDeletionService $service): View
    {
        $this->authorize('backup_artifacts.view');
        $backupArtifact->load([
            'device:id,name,management_ip,vendor,platform,model,site_id', 'device.site:id,name',
            'backupPolicy:id,name,method', 'backupExecution.device:id,name',
        ]);

        $preview = null;
        $confirmationPhrase = null;
        if (auth()->user()->can('backup_artifacts.delete')) {
            $preview = $service->preview($backupArtifact);
            $confirmationPhrase = DestructiveMode::confirmationPhrase(DestructiveMode::DELETE, $preview->resourceLabel);
        }

        return view('backup-artifacts.show', compact('backupArtifact', 'preview', 'confirmationPhrase'));
    }

    public function versions(Request $request, BackupArtifact $backupArtifact, ConfigurationVersions $service, ZteBackupBundle $zteBundle): Response|RedirectResponse
    {
        $this->authorize('backup_artifacts.download');
        abort_unless($backupArtifact->type === 'config' ||
            ($backupArtifact->type === 'binary' && $backupArtifact->backupPolicy?->method === 'a10_system'), 404);
        $backupArtifact->loadMissing('device:id,name,vendor,platform');
        $isOlt = $backupArtifact->device?->platform === 'olt';
        $zteConfiguration = $zteBundle->members($backupArtifact)
            ->first(fn (BackupArtifact $member) => strtolower($member->original_filename) === 'startrun.sav');
        if ($zteConfiguration && $zteConfiguration->id !== $backupArtifact->id) {
            return redirect()->route('backup-artifacts.versions', $zteConfiguration);
        }
        if ($isOlt && $service->isDatabaseFile($backupArtifact) && ($textArtifact = $service->latestTextArtifact($backupArtifact))) {
            return redirect()->route('backup-artifacts.versions', $textArtifact);
        }
        $selectedId = $request->validate(['version' => ['nullable', 'integer']])['version'] ?? null;
        $versions = $service->forArtifact($backupArtifact);
        $selected = $selectedId === null
            ? $versions->first()
            : $versions->first(fn ($version) => $version['artifact']->id === (int) $selectedId);
        abort_unless($selected, 404);
        $index = $versions->search(fn ($version) => $version['artifact']->id === $selected['artifact']->id);
        $previous = $versions->get($index + 1);
        $difference = $previous ? $service->diff($previous['artifact'], $selected['artifact']) : null;
        $isDatabaseFile = $service->isDatabaseFile($selected['artifact']);
        $textArtifact = $isDatabaseFile ? $service->latestTextArtifact($backupArtifact) : null;
        $comparisonTexts = $difference !== null
            ? ['previous' => $difference['before'], 'selected' => $difference['after']]
            : null;

        return response()->view('backup-artifacts.versions', compact('backupArtifact', 'versions', 'selected', 'previous', 'difference', 'isDatabaseFile', 'textArtifact', 'comparisonTexts'))
            ->header('Cache-Control', 'no-store, private');
    }

    public function a10Configuration(Request $request, BackupArtifact $backupArtifact, A10ConfigurationViewer $viewer): Response
    {
        $this->authorize('backup_artifacts.download');
        $slot = $request->validate(['slot' => ['required', 'in:pri,sec']])['slot'];
        $backupArtifact->load(['backupPolicy:id,method', 'device:id,name']);
        $content = $viewer->read($backupArtifact, $slot);
        abort_if($content === null, 404);

        return response()->view('backup-artifacts.a10-configuration', compact('backupArtifact', 'slot', 'content'))
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /**
     * FEATURES-FINAL-1 Part P: the `backup_artifacts.download` permission has
     * existed since ADMIN-2 with no route to back it — this closes that gap.
     * Reuses ArtifactStorage::verify() (the same path-safety/content-integrity
     * primitive retention and manual deletion already use) rather than
     * reading `relative_path` directly — a missing/tampered/renamed-device
     * artifact never reaches the filesystem call.
     */
    public function download(BackupArtifact $backupArtifact, ArtifactStorage $storage, ZteBackupBundle $zteBundle, HuaweiBackupBundle $huaweiBundle): BinaryFileResponse
    {
        $this->authorize('backup_artifacts.download');
        abort_unless($backupArtifact->status === 'available', 404);
        abort_if($backupArtifact->isTemporaryFtpUpload(), 404);
        $backupArtifact->load('backupExecution.device');

        $check = $storage->verify($backupArtifact);
        if ($check['result'] !== 'valid') {
            abort(404, 'Arquivo do artifact não está disponível.');
        }

        $isZteFtpOlt = $zteBundle->isFtpOlt($backupArtifact);
        $members = $isZteFtpOlt ? $zteBundle->members($backupArtifact) : collect();
        if ($isZteFtpOlt && ! preg_match('/\.zip\z/i', (string) $backupArtifact->original_filename)) {
            if ($members->isEmpty()) {
                $members = collect([$backupArtifact]);
            }
            $archive = $zteBundle->archive($members, $storage);
            abort_if($archive === null, 404, 'Conjunto da OLT não está disponível.');
            $response = response()->download($archive, $zteBundle->filename($backupArtifact), [
                'Content-Type' => 'application/zip',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
            $response->setPrivate();
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        }

        $members = $huaweiBundle->members($backupArtifact);
        if ($members->count() === 2) {
            $archive = $huaweiBundle->archive($members, $storage);
            abort_if($archive === null, 404, 'Conjunto da OLT não está disponível.');
            $response = response()->download($archive, $huaweiBundle->filename($backupArtifact), [
                'Content-Type' => 'application/zip',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ])->deleteFileAfterSend(true);
            $response->setPrivate();
            $response->headers->set('Cache-Control', 'no-store, private');

            return $response;
        }

        $extension = $backupArtifact->type === 'binary' && str_ends_with($backupArtifact->relative_path, '.tar.gz')
            ? 'tar.gz' : ($backupArtifact->backupExecution?->origin === 'ftp_received'
            && preg_match('/\.zip\z/i', (string) $backupArtifact->original_filename)
                ? 'zip'
                : (pathinfo($backupArtifact->relative_path, PATHINFO_EXTENSION) ?: 'bin'));
        $originalName = $backupArtifact->original_filename ?: ('artifact-'.$backupArtifact->id);
        $stem = $extension === 'tar.gz' && str_ends_with($originalName, '.tar.gz')
            ? substr($originalName, 0, -7) : pathinfo($originalName, PATHINFO_FILENAME);
        $filename = trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $stem), '-');
        $filename = ($filename ?: 'artifact-'.$backupArtifact->id).'.'.$extension;

        $response = response()->download($check['path'], $filename, [
            'Content-Type' => 'application/octet-stream',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function destroy(Request $request, BackupArtifact $backupArtifact, ArtifactDeletionService $service): RedirectResponse
    {
        $this->authorize('backup_artifacts.delete');

        $identifier = $backupArtifact->original_filename ?: ('artifact-'.$backupArtifact->id);
        $data = $request->validate(['confirmation' => ['required', 'string']]);

        if (! DestructiveMode::confirmed(DestructiveMode::DELETE, $identifier, $data['confirmation'])) {
            throw ValidationException::withMessages(['confirmation' => 'Frase de confirmação incorreta.']);
        }

        $service->delete($backupArtifact, $request->user()->id, $request->ip());

        return redirect()->route('backup-artifacts.show', $backupArtifact)
            ->with('success', 'Artefato excluído com sucesso. A execução de backup permanece no histórico.');
    }
}
