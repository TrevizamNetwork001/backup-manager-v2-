<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MegaSystemFingerprint
{
    private const URGENT_TABLES = ['users', 'credentials', 'integration_tokens'];

    /** Tables managed through the panel; operational history is backed up but does not trigger a new copy. */
    private const TABLES = [
        'users' => ['created_at', 'updated_at', 'remember_token'],
        'sites' => ['created_at', 'updated_at'],
        'devices' => ['created_at', 'updated_at', 'ssh_observed_algorithm', 'ssh_observed_fingerprint', 'ssh_observed_at'],
        'credentials' => ['created_at', 'updated_at'],
        'backup_policies' => ['created_at', 'updated_at'],
        'device_backup_policies' => ['created_at', 'updated_at'],
        'ftp_accounts' => ['created_at', 'updated_at', 'provisioned_at', 'sync_error', 'deletion_error', 'mikrotik_setup_status', 'mikrotik_setup_started_at', 'mikrotik_setup_completed_at', 'mikrotik_setup_error'],
        'notification_settings' => ['created_at', 'updated_at'],
        'application_settings' => ['created_at', 'updated_at', 'ftp_acl_applied_revision'],
        'integration_tokens' => ['created_at', 'updated_at'],
        'olt_ftp_integrations' => ['created_at', 'updated_at', 'test_execution_id', 'account_updated_at'],
        'mega_backup_settings' => ['created_at', 'updated_at', 'run_requested_at', 'last_attempt_at', 'last_success_at', 'last_error', 'last_system_fingerprint', 'last_urgent_fingerprint', 'detected_system_fingerprint', 'detected_system_at', 'notification_batch_started_at', 'notification_batch_first_copy_id'],
    ];

    public function current(): string
    {
        return $this->fingerprint(self::TABLES, true);
    }

    public function previousFormat(): string
    {
        return $this->fingerprint(self::TABLES, false);
    }

    public function urgent(): string
    {
        return $this->fingerprint(array_intersect_key(self::TABLES, array_fill_keys(self::URGENT_TABLES, true)), true);
    }

    private function fingerprint(array $tables, bool $ignoreAvatar): string
    {
        $hash = hash_init('sha256');
        foreach ($tables as $table => $ignored) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            hash_update($hash, $table."\n");
            foreach (DB::table($table)->orderBy('id')->cursor() as $row) {
                $values = (array) $row;
                foreach ($ignored as $column) {
                    unset($values[$column]);
                }
                if ($ignoreAvatar && $table === 'users') {
                    unset($values['avatar_path'], $values['avatar_preset']);
                }
                ksort($values);
                hash_update($hash, json_encode($values, JSON_THROW_ON_ERROR)."\n");
            }
        }

        return hash_final($hash);
    }
}
