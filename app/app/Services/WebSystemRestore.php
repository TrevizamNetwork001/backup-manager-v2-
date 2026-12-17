<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class WebSystemRestore
{
    private const MAX_BYTES = 8388608;

    private const MAX_AGE = 3600;

    public function __construct(private readonly SystemBackupArchive $archive) {}

    /** @return array{id:string,name:string,size:int,created_at:int}|null */
    public function staged(): ?array
    {
        $metadata = $this->metadata();
        if (! $metadata) {
            return null;
        }
        if (time() - ($metadata['created_at'] ?? 0) > self::MAX_AGE) {
            try {
                $this->cancel();
            } catch (RuntimeException) {
                // Another request can be using the staged archive.
            }

            return null;
        }

        return array_intersect_key($metadata, array_flip(['id', 'name', 'size', 'created_at']));
    }

    /** @return array{id:string,name:string,size:int,created_at:int} */
    public function stage(UploadedFile $file, string $key): array
    {
        $lock = $this->lock();
        try {
            return $this->stageLocked($file, $key);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function stageLocked(UploadedFile $file, string $key): array
    {
        if (! $file->isValid() || $file->getSize() < 1 || $file->getSize() > self::MAX_BYTES
            || ! preg_match('/\Abase64:[A-Za-z0-9+\/]{43}=\z/D', $key)) {
            throw new RuntimeException('invalid_restore_input');
        }
        $directory = $this->directory();
        $id = bin2hex(random_bytes(16));
        $archivePath = $directory.'/'.$id.'.bmdb';
        $dumpPath = $directory.'/'.$id.'.dump';
        $file->move($directory, $id.'.bmdb');
        chmod($archivePath, 0600);
        try {
            $this->validateArchive($archivePath, $dumpPath, $key);
            $metadata = [
                'id' => $id,
                'name' => $this->displayName($file->getClientOriginalName()),
                'size' => filesize($archivePath),
                'sha256' => hash_file('sha256', $archivePath),
                'created_at' => time(),
                'wrapped_key' => Crypt::encryptString($key),
            ];
            $previous = $this->metadata();
            $this->writePrivate($directory.'/current.json', json_encode($metadata, JSON_THROW_ON_ERROR));
            if ($previous && preg_match('/\A[a-f0-9]{32}\z/D', (string) ($previous['id'] ?? ''))) {
                @unlink($directory.'/'.$previous['id'].'.bmdb');
            }

            return array_intersect_key($metadata, array_flip(['id', 'name', 'size', 'created_at']));
        } catch (Throwable $error) {
            @unlink($archivePath);
            throw $error;
        } finally {
            @unlink($dumpPath);
        }
    }

    public function restore(string $id): string
    {
        $lock = $this->lock();
        try {
            return $this->restoreLocked($id);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function restoreLocked(string $id): string
    {
        $metadata = $this->metadata();
        if (! preg_match('/\A[a-f0-9]{32}\z/D', $id) || ! $metadata || ! hash_equals((string) ($metadata['id'] ?? ''), $id)
            || time() - ($metadata['created_at'] ?? 0) > self::MAX_AGE) {
            throw new RuntimeException('restore_expired');
        }
        $directory = $this->directory();
        $archivePath = $directory.'/'.$id.'.bmdb';
        if (! is_file($archivePath) || is_link($archivePath)
            || ! hash_equals((string) $metadata['sha256'], (string) hash_file('sha256', $archivePath))) {
            throw new RuntimeException('restore_file_changed');
        }
        $key = Crypt::decryptString($metadata['wrapped_key']);
        $dumpPath = $directory.'/'.$id.'.dump';
        $preparedDumpPath = $directory.'/'.$id.'.prepared.dump';
        $rollbackPath = $directory.'/rollback-'.$id.'.dump';
        $temporaryDatabase = 'bm_restore_'.substr($id, 0, 20);
        $database = $this->database();
        $previousOverride = is_file($this->keyOverridePath()) ? file_get_contents($this->keyOverridePath()) : null;
        $previousRecovery = is_file($this->recoveryKeyPath()) ? file_get_contents($this->recoveryKeyPath()) : null;
        if ($previousOverride === false || $previousRecovery === false) {
            throw new RuntimeException('restore_storage_unavailable');
        }
        $restored = false;
        $maintenance = false;
        $rollbackFailed = false;
        try {
            $this->validateArchive($archivePath, $dumpPath, $key);
            $currentMigrations = DB::table('migrations')->orderBy('migration')->pluck('migration')->implode("\n");
            $this->run(['createdb', ...$this->connectionArgs($database), $temporaryDatabase], $database, 30);
            try {
                $this->run(['pg_restore', ...$this->connectionArgs($database), '--no-owner', '--no-acl',
                    '--exit-on-error', '--dbname='.$temporaryDatabase, $dumpPath], $database, 180);
                $migrations = $this->run(['psql', ...$this->connectionArgs($database),
                    '--dbname='.$temporaryDatabase, '--tuples-only', '--no-align', '--command=SELECT migration FROM migrations ORDER BY migration'], $database, 30);
                if (trim($migrations) !== trim($currentMigrations)) {
                    $this->migrateTemporaryDatabase($temporaryDatabase, $key);
                    $migrations = $this->run(['psql', ...$this->connectionArgs($database),
                        '--dbname='.$temporaryDatabase, '--tuples-only', '--no-align', '--command=SELECT migration FROM migrations ORDER BY migration'], $database, 30);
                    if (trim($migrations) !== trim($currentMigrations)) {
                        throw new RuntimeException('restore_version_mismatch');
                    }
                }
                $this->run(['pg_dump', ...$this->connectionArgs($database), '--format=custom', '--compress=gzip:6',
                    '--no-owner', '--no-acl', '--file='.$preparedDumpPath, $temporaryDatabase], $database, 180);
                chmod($preparedDumpPath, 0600);
            } finally {
                $this->run(['dropdb', ...$this->connectionArgs($database), '--if-exists', $temporaryDatabase], $database, 30);
            }
            $this->run(['pg_dump', ...$this->connectionArgs($database), '--format=custom', '--compress=gzip:6',
                '--no-owner', '--no-acl', '--file='.$rollbackPath, $database['database']], $database, 180);
            chmod($rollbackPath, 0600);
            if (Artisan::call('down') !== 0) {
                throw new RuntimeException('restore_maintenance_failed');
            }
            $maintenance = true;
            DB::disconnect('pgsql');
            $this->restoreDump($preparedDumpPath, $database);
            $restored = true;
            $this->writePrivate($this->keyOverridePath(), 'APP_KEY='.$key."\n");
            $this->writePrivate($this->recoveryKeyPath(), 'APP_KEY='.$key."\n");
            config()->set('app.key', $key);
            DB::purge('pgsql');
            $userCount = $this->run(['psql', ...$this->connectionArgs($database), '--dbname='.$database['database'],
                '--tuples-only', '--no-align', '--command=SELECT count(*) FROM users'], $database, 30);
            if ((int) trim($userCount) < 1) {
                throw new RuntimeException('restore_invalid_database');
            }
            app(AuditEvents::class)->record('system.restored', 'system_restore', $id, 'Restauração do sistema',
                'success', ['rollback_file' => basename($rollbackPath)]);
            @unlink($directory.'/current.json');
            @unlink($archivePath);

            return basename($rollbackPath);
        } catch (Throwable $error) {
            if ($restored) {
                try {
                    $this->restoreDump($rollbackPath, $database);
                    $previousOverride === null
                        ? @unlink($this->keyOverridePath())
                        : $this->writePrivate($this->keyOverridePath(), $previousOverride);
                    $previousRecovery === null
                        ? @unlink($this->recoveryKeyPath())
                        : $this->writePrivate($this->recoveryKeyPath(), $previousRecovery);
                    DB::purge('pgsql');
                } catch (Throwable) {
                    $rollbackFailed = true;
                    throw new RuntimeException('restore_rollback_failed', 0, $error);
                }
            }
            throw $error;
        } finally {
            @unlink($dumpPath);
            @unlink($preparedDumpPath);
            if ($maintenance && ! $rollbackFailed) {
                Artisan::call('up');
            }
        }
    }

    public function cancel(): void
    {
        $lock = $this->lock();
        try {
            $this->cancelLocked();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function cancelLocked(): void
    {
        $metadata = $this->metadata();
        if ($metadata && preg_match('/\A[a-f0-9]{32}\z/D', (string) ($metadata['id'] ?? ''))) {
            @unlink($this->directory().'/'.$metadata['id'].'.bmdb');
        }
        @unlink($this->directory().'/current.json');
    }

    private function validateArchive(string $archive, string $dump, string $key): void
    {
        try {
            $this->archive->decryptFile($archive, $dump, $key);
            $list = $this->run(['pg_restore', '--list', $dump], null, 30);
            foreach (['users', 'devices', 'backup_policies', 'credentials', 'migrations'] as $table) {
                if (! preg_match('/\bTABLE public '.preg_quote($table, '/').'\b/', $list)) {
                    throw new RuntimeException('restore_invalid_database');
                }
            }
        } catch (Throwable) {
            throw new RuntimeException('restore_invalid_archive');
        }
    }

    private function restoreDump(string $dump, array $database): void
    {
        $this->run(['pg_restore', ...$this->connectionArgs($database), '--no-owner', '--no-acl',
            '--clean', '--if-exists', '--single-transaction', '--dbname='.$database['database'], $dump], $database, 180);
    }

    private function migrateTemporaryDatabase(string $temporaryDatabase, string $key): void
    {
        $activeKey = config('app.key');
        $activeDatabase = config('database.connections.pgsql.database');
        config()->set('app.key', $key);
        config()->set('database.connections.pgsql.database', $temporaryDatabase);
        DB::purge('pgsql');
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        try {
            if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
                throw new RuntimeException('restore_version_mismatch');
            }
        } catch (Throwable) {
            throw new RuntimeException('restore_version_mismatch');
        } finally {
            DB::disconnect('pgsql');
            config()->set('database.connections.pgsql.database', $activeDatabase);
            config()->set('app.key', $activeKey);
            DB::purge('pgsql');
            app()->forgetInstance('encrypter');
            Crypt::clearResolvedInstance('encrypter');
        }
    }

    private function database(): array
    {
        $database = config('database.connections.pgsql');
        if (config('database.default') !== 'pgsql' || ! is_array($database)) {
            throw new RuntimeException('restore_database_unavailable');
        }

        return $database;
    }

    private function connectionArgs(array $database): array
    {
        return ['--host='.(string) $database['host'], '--port='.(string) $database['port'],
            '--username='.(string) $database['username']];
    }

    private function run(array $command, ?array $database, int $timeout): string
    {
        $process = new Process($command, null, $database ? ['PGPASSWORD' => (string) $database['password']] : []);
        $process->setTimeout($timeout);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('restore_command_failed');
        }

        return $process->getOutput();
    }

    private function directory(): string
    {
        $directory = storage_path('app/private/recovery/web-restore');
        if (is_link($directory) || ! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('restore_storage_unavailable');
        }

        return $directory;
    }

    private function keyOverridePath(): string
    {
        return storage_path('app/private/recovery/APP_KEY.override');
    }

    private function recoveryKeyPath(): string
    {
        return storage_path('app/private/recovery/APP_KEY');
    }

    private function lock()
    {
        $path = $this->directory().'/operation.lock';
        $handle = fopen($path, 'c');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle !== false) {
                fclose($handle);
            }
            throw new RuntimeException('restore_busy');
        }
        chmod($path, 0600);

        return $handle;
    }

    private function metadata(): ?array
    {
        $path = $this->directory().'/current.json';
        if (! is_file($path) || is_link($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    private function writePrivate(string $path, string $contents): void
    {
        $temporary = $path.'.'.bin2hex(random_bytes(8));
        if (file_put_contents($temporary, $contents, LOCK_EX) === false) {
            throw new RuntimeException('restore_storage_unavailable');
        }
        chmod($temporary, 0600);
        if (! rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('restore_storage_unavailable');
        }
    }

    private function displayName(string $original): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename(str_replace('\\', '/', $original)));

        return $name !== '' ? substr($name, 0, 100) : 'backup.bmdb';
    }
}
