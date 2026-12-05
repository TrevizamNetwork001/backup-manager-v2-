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

    public function audit(Request $request): JsonResponse
    {
        return $this->listing($request, 'audit_events', ['id', 'actor_user_id', 'action', 'resource_type', 'result', 'created_at']);
    }

    public function alerts(Request $request): JsonResponse
    {
        return $this->listing($request, 'notification_states', ['condition_key', 'active', 'last_notified_at', 'updated_at'], 'condition_key');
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
