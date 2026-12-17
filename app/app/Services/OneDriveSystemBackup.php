<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class OneDriveSystemBackup
{
    public const ERRORS = [
        'database_not_postgres' => 'O banco não está configurado como PostgreSQL.',
        'temporary_file_unavailable' => 'Não foi possível criar o arquivo temporário.',
        'database_dump_failed' => 'A cópia do banco falhou.',
        'archive_io_failed' => 'Não foi possível ler ou gravar a cópia.',
        'empty_database_dump' => 'A cópia do banco ficou vazia.',
        'app_key_missing' => 'A chave de recuperação da instância está ausente.',
        'app_key_invalid' => 'A chave de recuperação da instância é inválida.',
        'token_refresh_failed' => 'A autorização Microsoft expirou ou foi revogada. Reconecte o OneDrive.',
        'archive_missing' => 'O arquivo criptografado não está disponível.',
        'onedrive_folder_failed' => 'O OneDrive não abriu a pasta da aplicação.',
        'upload_session_failed' => 'O OneDrive não iniciou o envio.',
        'upload_chunk_failed' => 'O envio do arquivo foi interrompido.',
        'upload_verification_failed' => 'O tamanho confirmado pelo OneDrive não corresponde ao arquivo enviado.',
        'unexpected_error' => 'Ocorreu uma falha inesperada no envio.',
    ];

    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const LOGIN = 'https://login.microsoftonline.com/common/oauth2/v2.0';

    private const CHUNK = 10485760; // 10 MiB; divisible by 320 KiB.

    public function __construct(
        private readonly SystemBackupArchive $archive,
        private readonly InstanceTimezone $timezone,
        private readonly NotificationSettings $notifications,
        private readonly NotificationManager $notificationManager,
    ) {}

    public function settings(): object
    {
        return DB::table('system_backup_settings')->where('id', 1)->first();
    }

    public function scope(string $accountType): string
    {
        return 'offline_access '.($accountType === 'business' ? 'Files.ReadWrite' : 'Files.ReadWrite.AppFolder');
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        $this->requireEnabled();
        $settings = $this->settings();
        if (! $settings->client_id || ! $settings->client_secret) {
            throw new RuntimeException('client_not_configured');
        }

        return self::LOGIN.'/authorize?'.http_build_query([
            'client_id' => $settings->client_id,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'response_mode' => 'query',
            'scope' => $this->scope($settings->account_type),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, string $redirectUri): void
    {
        $this->requireEnabled();
        $settings = $this->settings();
        $response = Http::timeout(20)->asForm()->post(self::LOGIN.'/token', [
            'client_id' => $settings->client_id,
            'client_secret' => Crypt::decryptString($settings->client_secret),
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
            'scope' => $this->scope($settings->account_type),
        ]);
        $refreshToken = $response->json('refresh_token');
        if (! $response->successful() || ! is_string($refreshToken) || $refreshToken === '') {
            throw new RuntimeException('authorization_failed');
        }
        DB::table('system_backup_settings')->where('id', 1)->update([
            'refresh_token' => Crypt::encryptString($refreshToken),
            'enabled' => false,
            'last_error' => null,
            'updated_at' => now(),
        ]);
    }

    public function runIfDue(bool $force = false): ?bool
    {
        if (! config('backup.onedrive_enabled')) {
            return null;
        }
        if (! Schema::hasTable('system_backup_settings')) {
            return null;
        }
        $settings = $this->settings();
        if (! $settings->enabled || ! $settings->refresh_token) {
            return null;
        }
        $now = $this->timezone->localNow();
        $lastAttempt = $settings->last_attempt_at
            ? CarbonImmutable::parse($settings->last_attempt_at, 'UTC')->setTimezone($this->timezone->get()) : null;
        $scheduled = $now->format('H:i') >= $settings->scheduled_time
            && $lastAttempt?->toDateString() !== $now->toDateString();
        if (! $force && ! $settings->run_requested_at && ! $scheduled) {
            return null;
        }
        DB::table('system_backup_settings')->where('id', 1)->update([
            'last_attempt_at' => now(), 'run_requested_at' => null,
            'last_error' => null, 'updated_at' => now(),
        ]);
        $file = null;
        try {
            $token = $this->accessToken();
            $file = $this->archive->create();
            $name = 'backup-manager-db-'.$now->utc()->format('Ymd-His').'.bmdb';
            $this->upload($token, $file, $name);
            DB::table('system_backup_settings')->where('id', 1)->update([
                'last_success_at' => now(), 'last_file_name' => $name,
                'last_error' => null, 'updated_at' => now(),
            ]);
            $this->notify('recovery', 'info', 'Cópia do sistema concluída', 'O banco de dados criptografado foi enviado ao OneDrive.');

            return true;
        } catch (\Throwable $e) {
            $code = $e instanceof RuntimeException ? $e->getMessage() : 'unexpected_error';
            if (! preg_match('/\A[a-z_]{3,80}\z/D', $code)) {
                $code = 'unexpected_error';
            }
            DB::table('system_backup_settings')->where('id', 1)->update([
                'last_error' => $code, 'updated_at' => now(),
            ]);
            $this->notify('alert', 'warning', 'Falha na cópia do sistema', 'A cópia para o OneDrive falhou. Confira Configurações → Backup do sistema.');

            return false;
        } finally {
            if ($file) {
                @unlink($file);
            }
        }
    }

    private function accessToken(): string
    {
        $settings = $this->settings();
        $response = Http::timeout(20)->asForm()->post(self::LOGIN.'/token', [
            'client_id' => $settings->client_id,
            'client_secret' => Crypt::decryptString($settings->client_secret),
            'refresh_token' => Crypt::decryptString($settings->refresh_token),
            'grant_type' => 'refresh_token',
            'scope' => $this->scope($settings->account_type),
        ]);
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException('token_refresh_failed');
        }
        $next = $response->json('refresh_token');
        if (is_string($next) && $next !== '') {
            DB::table('system_backup_settings')->where('id', 1)->update([
                'refresh_token' => Crypt::encryptString($next), 'updated_at' => now(),
            ]);
        }

        return $token;
    }

    private function requireEnabled(): void
    {
        if (! config('backup.onedrive_enabled')) {
            throw new RuntimeException('onedrive_disabled');
        }
    }

    private function upload(string $token, string $file, string $name): void
    {
        $size = filesize($file);
        if ($size === false || $size < 1) {
            throw new RuntimeException('archive_missing');
        }
        $folder = $this->graph($token)->get(self::GRAPH.'/me/drive/special/approot');
        $folderId = $folder->json('id');
        if (! $folder->successful() || ! is_string($folderId) || $folderId === '') {
            throw new RuntimeException('onedrive_folder_failed');
        }
        $session = $this->graph($token)->post(
            self::GRAPH.'/me/drive/items/'.rawurlencode($folderId).':/'.rawurlencode($name).':/createUploadSession',
            ['item' => ['@microsoft.graph.conflictBehavior' => 'fail', 'name' => $name, 'fileSize' => $size]]
        );
        $uploadUrl = $session->json('uploadUrl');
        if (! $session->successful() || ! is_string($uploadUrl) || ! $this->allowedUploadUrl($uploadUrl)) {
            throw new RuntimeException('upload_session_failed');
        }
        $stream = fopen($file, 'rb');
        if ($stream === false) {
            throw new RuntimeException('archive_io_failed');
        }
        try {
            $offset = 0;
            while ($offset < $size) {
                $chunk = fread($stream, min(self::CHUNK, $size - $offset));
                if ($chunk === false || $chunk === '') {
                    throw new RuntimeException('archive_io_failed');
                }
                $end = $offset + strlen($chunk) - 1;
                $result = Http::timeout(90)->withBody($chunk, 'application/octet-stream')->withHeaders([
                    'Content-Length' => (string) strlen($chunk),
                    'Content-Range' => "bytes {$offset}-{$end}/{$size}",
                ])->put($uploadUrl);
                if ($end + 1 < $size && $result->status() !== 202) {
                    throw new RuntimeException('upload_chunk_failed');
                }
                if ($end + 1 === $size && ! $this->validFinalResponse($result, $size)) {
                    throw new RuntimeException('upload_verification_failed');
                }
                $offset = $end + 1;
            }
        } finally {
            fclose($stream);
        }
    }

    private function graph(string $token): PendingRequest
    {
        return Http::timeout(30)->withToken($token)->acceptJson();
    }

    private function allowedUploadUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');

        return ($parts['scheme'] ?? null) === 'https' && ! isset($parts['user']) && ! isset($parts['pass'])
            && (! isset($parts['port']) || $parts['port'] === 443)
            && (str_ends_with($host, '.1drv.com') || str_ends_with($host, '.sharepoint.com'));
    }

    private function validFinalResponse(Response $response, int $size): bool
    {
        return in_array($response->status(), [200, 201], true)
            && is_string($response->json('id')) && (int) $response->json('size') === $size;
    }

    private function notify(string $kind, string $severity, string $title, string $body): void
    {
        try {
            if ($this->notifications->ready()) {
                $this->notificationManager->enqueue($kind, null, $severity, $title, $body);
            }
        } catch (\Throwable) {
            // A notification failure must not change the verified upload result.
        }
    }
}
