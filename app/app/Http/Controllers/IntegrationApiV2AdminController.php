<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntegrationApiV2AdminController extends Controller
{
    public function users(Request $request): JsonResponse
    {
        return $this->listing($request, 'users', ['id', 'name', 'role', 'is_active', 'created_at']);
    }

    public function user(int $user): JsonResponse
    {
        $row = DB::table('users')->where('id', $user)
            ->first(['id', 'name', 'role', 'is_active', 'operator_permissions', 'created_at']);
        abort_unless($row !== null, 404);
        $data = (array) $row;
        $data['operator_permissions'] = json_decode($data['operator_permissions'] ?? 'null', true);
        $data['created_at'] = CarbonImmutable::parse($data['created_at'], 'UTC')->toIso8601String();

        return response()->json(['data' => $data]);
    }

    public function audit(Request $request): JsonResponse
    {
        return $this->listing($request, 'audit_events', ['id', 'actor_user_id', 'action', 'resource_type', 'result', 'created_at']);
    }

    public function alerts(Request $request): JsonResponse
    {
        return $this->listing($request, 'notification_states', ['condition_key', 'active', 'last_notified_at', 'updated_at'], 'condition_key');
    }

    public function notificationDeliveries(Request $request): JsonResponse
    {
        return $this->listing($request, 'notification_queue',
            ['id', 'kind', 'severity', 'status', 'attempts', 'next_attempt_at', 'sent_at', 'created_at']);
    }

    public function backupCopies(Request $request): JsonResponse
    {
        return $this->listing($request, 'telegram_backup_sends',
            ['id', 'backup_artifact_id', 'status', 'attempts', 'sent_at', 'bytes', 'error_code', 'created_at']);
    }

    public function tokens(Request $request): JsonResponse
    {
        return $this->listing($request, 'integration_tokens',
            ['id', 'name', 'scope', 'expires_at', 'revoked_at', 'created_at']);
    }

    public function notifications(): JsonResponse
    {
        $settings = DB::table('notification_settings')->where('id', 1)
            ->first(['enabled', 'cooldown_minutes', 'maintenance_enabled', 'maintenance_start',
                'maintenance_end', 'daily_enabled', 'daily_time', 'weekly_enabled',
                'weekly_time', 'weekly_day', 'backup_copy_enabled']);

        return response()->json(['data' => [
            'settings' => $settings,
            'delivery_counts' => [
                'pending' => DB::table('notification_queue')->where('status', 'pending')->count(),
                'failed_last_24h' => DB::table('notification_queue')->where('status', 'failed')
                    ->where('created_at', '>=', now()->subDay())->count(),
                'sent' => DB::table('notification_queue')->where('status', 'sent')->count(),
            ],
            'backup_copy_counts' => [
                'pending' => DB::table('telegram_backup_sends')->where('status', 'pending')->count(),
                'failed_last_24h' => DB::table('telegram_backup_sends')->where('status', 'failed')
                    ->where('updated_at', '>=', now()->subDay())->count(),
                'sent' => DB::table('telegram_backup_sends')->where('status', 'sent')->count(),
            ],
        ]]);
    }

    public function settings(): JsonResponse
    {
        $settings = DB::table('application_settings')->where('id', 1)
            ->first(['timezone', 'retention_enabled', 'ftp_acl_revision', 'ftp_acl_applied_revision', 'integration_api_enabled']);

        return response()->json(['data' => $settings]);
    }

    private function listing(Request $request, string $table, array $fields, string $order = 'id'): JsonResponse
    {
        $input = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $paginator = DB::table($table)->select($fields)->orderBy($order, 'desc')
            ->paginate((int) ($input['per_page'] ?? 25))
            ->appends(collect($input)->except('page')->all());
        $rows = array_map(function ($item): array {
            $row = (array) $item;
            foreach ($row as $field => $value) {
                if ($value !== null && str_ends_with($field, '_at')) {
                    $row[$field] = CarbonImmutable::parse($value, 'UTC')->toIso8601String();
                }
            }

            return $row;
        }, $paginator->items());

        return response()->json([
            'data' => $rows,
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
}
