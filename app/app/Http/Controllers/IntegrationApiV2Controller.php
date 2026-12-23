<?php

namespace App\Http\Controllers;

use App\Models\BackupArtifact;
use App\Reports\FailureReportQuery;
use App\Services\ArtifactStorage;
use App\Services\DeviceBackupHealth;
use App\Services\EngineHealth;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class IntegrationApiV2Controller extends Controller
{
    private const RESOURCES = [
        'sites' => ['table' => 'sites', 'fields' => ['id', 'name', 'code', 'location', 'is_active', 'created_at'], 'filters' => ['is_active' => 'bool']],
        'devices' => ['table' => 'devices', 'fields' => ['id', 'site_id', 'name', 'vendor', 'platform', 'device_kind', 'device_function', 'model', 'is_active', 'expected_ftp_interval_hours', 'created_at'], 'filters' => ['site_id' => 'id', 'vendor' => 'text', 'is_active' => 'bool']],
        'credentials' => ['table' => 'credentials', 'fields' => ['id', 'device_id', 'name', 'type', 'port', 'is_active', 'created_at'], 'filters' => ['device_id' => 'id']],
        'ftp_accounts' => ['table' => 'ftp_accounts', 'fields' => ['id', 'device_id', 'purpose', 'is_active', 'provisioned_at', 'mikrotik_setup_status', 'mikrotik_schedule_time', 'created_at'], 'filters' => ['device_id' => 'id']],
        'ftp_receipts' => ['table' => 'ftp_received_files', 'fields' => ['id', 'ftp_account_id', 'size_bytes', 'status', 'error_code', 'received_at'], 'filters' => ['ftp_account_id' => 'id', 'status' => 'text']],
        'ftp_integrations' => ['table' => 'olt_ftp_integrations', 'fields' => ['id', 'device_id', 'test_association_id', 'test_execution_id', 'olt_confirmed_at', 'account_updated_at', 'created_at'], 'filters' => ['device_id' => 'id']],
        'policies' => ['table' => 'backup_policies', 'fields' => ['id', 'name', 'method', 'artifact_mode', 'schedule_type', 'schedule_time', 'schedule_weekday', 'schedule_start_date', 'retention_days', 'retention_count', 'is_active', 'archived_at', 'created_at'], 'filters' => ['method' => 'text', 'is_active' => 'bool']],
        'associations' => ['table' => 'device_backup_policies', 'fields' => ['id', 'device_id', 'backup_policy_id', 'credential_id', 'is_active', 'archived_at', 'created_at'], 'filters' => ['device_id' => 'id', 'backup_policy_id' => 'id']],
        'executions' => ['table' => 'backup_executions', 'fields' => ['id', 'device_id', 'backup_policy_id', 'device_backup_policy_id', 'origin', 'status', 'attempt', 'max_attempts', 'error_code', 'scheduled_for', 'started_at', 'finished_at', 'created_at'], 'filters' => ['device_id' => 'id', 'backup_policy_id' => 'id', 'status' => 'text', 'date_from' => 'date', 'date_to' => 'date']],
        'artifacts' => ['table' => 'backup_artifacts', 'fields' => ['id', 'device_id', 'backup_policy_id', 'backup_execution_id', 'type', 'status', 'size_bytes', 'validated_at', 'created_at'], 'filters' => ['device_id' => 'id', 'status' => 'text']],
    ];

    public function capabilities(): JsonResponse
    {
        return response()->json(['data' => [
            'version' => 'v2', 'methods' => ['GET'],
            'modules' => ['health', 'system-health', 'summary', 'backup-health', 'device-health', 'reports', 'sites', 'devices',
                'credentials', 'ftp', 'policies', 'associations', 'executions', 'artifacts'],
            'admin_modules' => ['users', 'audit', 'alerts', 'settings'],
            'artifact_download' => ['scope' => 'read_artifacts', 'accepted_scopes' => ['read_artifacts', 'read_all'],
                'path' => '/api/v2/artifacts/{id}/download'],
            'documentation' => 'docs/API_REFERENCE_V2.md',
        ]]);
    }

    public function backupHealth(DeviceBackupHealth $health): JsonResponse
    {
        $summary = $health->summary(null);
        $problems = array_map(function (array $device): array {
            if ($device['last_ftp_success_at'] !== null) {
                $device['last_ftp_success_at'] = CarbonImmutable::parse($device['last_ftp_success_at'], 'UTC')->toIso8601String();
            }

            return $device;
        }, $summary['problem_devices']);

        return response()->json(['data' => [
            'counts' => $summary['counts'], 'problem_devices' => $problems,
            'problem_devices_total' => $summary['problem_devices_total'],
            'generated_at' => now()->toIso8601String(),
        ]]);
    }

    public function systemHealth(EngineHealth $health): JsonResponse
    {
        $report = $health->report();

        return response()->json(['data' => [
            'overall_status' => $report['overall_status'],
            'checked_at' => $report['checked_at'],
            'checks' => array_map(fn (array $check) => array_intersect_key($check,
                array_flip(['check', 'status', 'code', 'checked_at'])), $report['checks']),
        ]]);
    }

    public function reportSummary(): JsonResponse
    {
        $since = now()->subDay();

        return response()->json(['data' => [
            'sites' => DB::table('sites')->count(),
            'devices' => DB::table('devices')->count(),
            'active_policies' => DB::table('backup_policies')->where('is_active', true)->count(),
            'active_ftp_accounts' => DB::table('ftp_accounts')->where('is_active', true)->count(),
            'available_artifacts' => DB::table('backup_artifacts')->where('status', 'available')->count(),
            'executions_last_24h' => [
                'succeeded' => DB::table('backup_executions')->where('created_at', '>=', $since)->where('status', 'succeeded')->count(),
                'failed' => DB::table('backup_executions')->where('created_at', '>=', $since)->whereIn('status', ['failed', 'timed_out'])->count(),
            ],
            'generated_at' => now()->toIso8601String(),
        ]]);
    }

    public function deviceHealth(Request $request, DeviceBackupHealth $health): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'site_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['healthy', 'warning', 'critical', 'unknown'])],
        ]);
        $rows = collect($health->rows())
            ->when(isset($filters['site_id']), fn ($items) => $items->where('site_id', (int) $filters['site_id']))
            ->when(isset($filters['status']), fn ($items) => $items->where('status', $filters['status']))
            ->values();
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $fields = ['device_id', 'name', 'site_id', 'vendor', 'model', 'method', 'methods',
            'policy_name', 'policy_names', 'has_policy', 'last_backup_at', 'last_success_at',
            'last_ftp_success_at', 'last_failure_at', 'latest_artifact_size',
            'consecutive_failures', 'status', 'reason'];
        $items = $rows->forPage($page, $perPage)->map(function (array $row) use ($fields): array {
            $safe = array_intersect_key($row, array_flip($fields));

            return $this->normalize($safe);
        })->values()->all();
        $paginator = new LengthAwarePaginator($items, $rows->count(), $perPage, $page, ['path' => $request->url()]);
        $paginator->appends(collect($filters)->except('page')->all());

        return response()->json([
            'data' => $items,
            'links' => ['first' => $paginator->url(1), 'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl()],
            'meta' => ['current_page' => $page, 'per_page' => $perPage,
                'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
        ]);
    }

    public function reportFailures(Request $request, FailureReportQuery $report): JsonResponse
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(ReportPeriod::OPTIONS)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'site_id' => ['nullable', 'integer', 'min:1'],
            'vendor' => ['nullable', 'string', 'max:100'],
        ]);

        return response()->json(['data' => [
            'by_error_code' => array_map(fn (array $row) => $this->normalize($row), $report->byErrorCode($filters)),
            'by_device' => array_map(fn ($row) => $this->normalize((array) $row), $report->byDevice($filters)),
        ]]);
    }

    public function sites(Request $request): JsonResponse
    {
        return $this->listing($request, 'sites');
    }

    public function site(int $site): JsonResponse
    {
        return $this->detail('sites', $site);
    }

    public function devices(Request $request): JsonResponse
    {
        return $this->listing($request, 'devices');
    }

    public function device(int $device): JsonResponse
    {
        return $this->detail('devices', $device);
    }

    public function credentials(Request $request): JsonResponse
    {
        return $this->listing($request, 'credentials');
    }

    public function ftpAccounts(Request $request): JsonResponse
    {
        return $this->listing($request, 'ftp_accounts');
    }

    public function ftpReceipts(Request $request): JsonResponse
    {
        return $this->listing($request, 'ftp_receipts');
    }

    public function ftpIntegrations(Request $request): JsonResponse
    {
        return $this->listing($request, 'ftp_integrations');
    }

    public function policies(Request $request): JsonResponse
    {
        return $this->listing($request, 'policies');
    }

    public function associations(Request $request): JsonResponse
    {
        return $this->listing($request, 'associations');
    }

    public function executions(Request $request): JsonResponse
    {
        return $this->listing($request, 'executions');
    }

    public function execution(int $execution): JsonResponse
    {
        return $this->detail('executions', $execution);
    }

    public function artifacts(Request $request): JsonResponse
    {
        return $this->listing($request, 'artifacts');
    }

    public function artifact(int $artifact): JsonResponse
    {
        return $this->detail('artifacts', $artifact);
    }

    public function downloadArtifact(BackupArtifact $artifact, ArtifactStorage $storage): BinaryFileResponse
    {
        abort_unless($artifact->status === 'available' && ! $artifact->isTemporaryFtpUpload(), 404);
        $check = $storage->verify($artifact);
        abort_unless($check['result'] === 'valid', 404);

        $originalName = (string) $artifact->original_filename;
        $extension = str_ends_with((string) $artifact->relative_path, '.tar.gz') ? 'tar.gz'
            : (preg_match('/\.zip\z/i', $originalName) ? 'zip'
                : pathinfo((string) $artifact->relative_path, PATHINFO_EXTENSION));
        $filename = 'backup-'.$artifact->id.'.'.($extension ?: 'bin');
        $response = response()->download($check['path'], $filename, [
            'Content-Type' => 'application/octet-stream',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function listing(Request $request, string $resource): JsonResponse
    {
        $definition = self::RESOURCES[$resource];
        $rules = ['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'between:1,100']];
        foreach ($definition['filters'] as $field => $type) {
            $rules[$field] = match ($type) {
                'id' => ['nullable', 'integer', 'min:1'],
                'bool' => ['nullable', Rule::in(['0', '1'])],
                'date' => ['nullable', 'date_format:Y-m-d'],
                default => ['nullable', 'string', 'max:100'],
            };
        }
        $filters = $request->validate($rules);
        $query = DB::table($definition['table'])->select($definition['fields']);
        foreach ($definition['filters'] as $field => $type) {
            if (! isset($filters[$field])) {
                continue;
            }
            if ($field === 'date_from' || $field === 'date_to') {
                $query->whereDate('created_at', $field === 'date_from' ? '>=' : '<=', $filters[$field]);
            } else {
                $query->where($field, $type === 'bool' ? $filters[$field] === '1' : $filters[$field]);
            }
        }
        $query->orderBy('id', in_array($resource, ['executions', 'artifacts', 'ftp_receipts'], true) ? 'desc' : 'asc');

        return $this->paginated($request, $query, $filters);
    }

    private function detail(string $resource, int $id): JsonResponse
    {
        $definition = self::RESOURCES[$resource];
        $row = DB::table($definition['table'])->select($definition['fields'])->where('id', $id)->first();
        abort_unless($row !== null, 404);

        return response()->json(['data' => $this->normalize((array) $row)]);
    }

    private function paginated(Request $request, Builder $query, array $filters): JsonResponse
    {
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 25))
            ->appends(collect($filters)->except('page')->all());

        return response()->json([
            'data' => array_map(fn ($row) => $this->normalize((array) $row), $paginator->items()),
            'links' => [
                'first' => $paginator->url(1), 'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(),
                'total' => $paginator->total(), 'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    private function normalize(array $row): array
    {
        foreach ($row as $field => $value) {
            if ($value !== null && str_ends_with($field, '_at')) {
                $row[$field] = CarbonImmutable::parse($value, 'UTC')->toIso8601String();
            }
        }

        return $row;
    }
}
