<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class SystemBackupArchive
{
    private const MAGIC = 'BMDB1';

    private const CHUNK = 1048576;

    /** Create an encrypted PostgreSQL dump in a private temporary file. Caller removes it. */
    public function create(): string
    {
        $db = config('database.connections.pgsql');
        if (config('database.default') !== 'pgsql' || ! is_array($db)) {
            throw new RuntimeException('database_not_postgres');
        }

        $dump = tempnam(sys_get_temp_dir(), 'bm-db-');
        $archive = tempnam(sys_get_temp_dir(), 'bm-archive-');
        if ($dump === false || $archive === false) {
            if ($dump !== false) {
                @unlink($dump);
            }
            if ($archive !== false) {
                @unlink($archive);
            }
            throw new RuntimeException('temporary_file_unavailable');
        }
        chmod($dump, 0600);
        chmod($archive, 0600);

        try {
            $process = new Process([
                'pg_dump', '--format=custom', '--compress=gzip:6', '--no-owner', '--no-acl',
                '--host='.(string) $db['host'], '--port='.(string) $db['port'],
                '--username='.(string) $db['username'], '--dbname='.(string) $db['database'],
                '--file='.$dump,
            ], null, ['PGPASSWORD' => (string) $db['password']]);
            $process->setTimeout(600);
            $process->run();
            if (! $process->isSuccessful() || filesize($dump) === 0) {
                throw new RuntimeException('database_dump_failed');
            }
            $this->encryptFile($dump, $archive);

            return $archive;
        } catch (\Throwable $e) {
            @unlink($archive);
            throw $e;
        } finally {
            @unlink($dump);
        }
    }

    public function encryptFile(string $input, string $output): void
    {
        $source = fopen($input, 'rb');
        $target = fopen($output, 'wb');
        if ($source === false || $target === false) {
            throw new RuntimeException('archive_io_failed');
        }
        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
            $this->write($target, self::MAGIC.$header);
            $current = fread($source, self::CHUNK);
            if ($current === false || $current === '') {
                throw new RuntimeException('empty_database_dump');
            }
            do {
                $next = fread($source, self::CHUNK);
                if ($next === false) {
                    throw new RuntimeException('archive_io_failed');
                }
                $ciphertext = sodium_crypto_secretstream_xchacha20poly1305_push(
                    $state, $current, '', $next === ''
                        ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                        : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE
                );
                $this->write($target, pack('N', strlen($ciphertext)).$ciphertext);
                $current = $next;
            } while ($current !== '');
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    public function decryptFile(string $input, string $output, ?string $recoveryKey = null): void
    {
        if (file_exists($output)) {
            throw new RuntimeException('output_already_exists');
        }
        $source = fopen($input, 'rb');
        if ($source === false) {
            throw new RuntimeException('archive_io_failed');
        }
        $target = fopen($output, 'xb');
        if ($target === false) {
            fclose($source);
            throw new RuntimeException('archive_io_failed');
        }
        chmod($output, 0600);
        try {
            $prefix = $this->readExactly($source, strlen(self::MAGIC) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if (! str_starts_with($prefix, self::MAGIC)) {
                throw new RuntimeException('invalid_archive');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($prefix, strlen(self::MAGIC)), $this->key($recoveryKey));
            $final = false;
            while (! feof($source)) {
                $lengthBytes = fread($source, 4);
                if ($lengthBytes === '') {
                    break;
                }
                if ($lengthBytes === false || strlen($lengthBytes) !== 4) {
                    throw new RuntimeException('invalid_archive');
                }
                $length = unpack('N', $lengthBytes)[1];
                if ($length < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES || $length > self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
                    throw new RuntimeException('invalid_archive');
                }
                $plain = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $this->readExactly($source, $length));
                if ($plain === false) {
                    throw new RuntimeException('wrong_key_or_corrupt_archive');
                }
                [$bytes, $tag] = $plain;
                $this->write($target, $bytes);
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    $final = true;
                    if (fread($source, 1) !== '') {
                        throw new RuntimeException('invalid_archive');
                    }
                    break;
                }
            }
            if (! $final) {
                throw new RuntimeException('incomplete_archive');
            }
        } catch (\Throwable $e) {
            fclose($target);
            fclose($source);
            @unlink($output);
            throw $e;
        }
        fclose($target);
        fclose($source);
    }

    /** Compress before encryption; encrypted bytes do not compress usefully. */
    public function encryptGzipFile(string $input, string $output): void
    {
        $compressed = tempnam(sys_get_temp_dir(), 'bm-gzip-');
        if ($compressed === false) {
            throw new RuntimeException('temporary_file_unavailable');
        }
        chmod($compressed, 0600);
        $source = fopen($input, 'rb');
        $target = gzopen($compressed, 'wb6');
        if ($source === false || $target === false) {
            if ($source !== false) {
                fclose($source);
            }
            if ($target !== false) {
                gzclose($target);
            }
            @unlink($compressed);
            throw new RuntimeException('archive_io_failed');
        }
        try {
            while (! feof($source)) {
                $chunk = fread($source, self::CHUNK);
                if ($chunk === false) {
                    throw new RuntimeException('archive_io_failed');
                }
                $offset = 0;
                while ($offset < strlen($chunk)) {
                    $written = gzwrite($target, substr($chunk, $offset));
                    if ($written === false || $written === 0) {
                        throw new RuntimeException('archive_io_failed');
                    }
                    $offset += $written;
                }
            }
            if (! gzclose($target)) {
                $target = null;
                throw new RuntimeException('archive_io_failed');
            }
            $target = null;
            fclose($source);
            $source = null;
            $this->encryptFile($compressed, $output);
        } finally {
            if ($source !== null) {
                fclose($source);
            }
            if ($target !== null) {
                gzclose($target);
            }
            @unlink($compressed);
        }
    }

    public function decryptGzipFile(string $input, string $output): void
    {
        if (file_exists($output)) {
            throw new RuntimeException('output_already_exists');
        }
        $compressed = sys_get_temp_dir().'/bm-gzip-'.bin2hex(random_bytes(16));
        try {
            $this->decryptFile($input, $compressed);
            $source = gzopen($compressed, 'rb');
            $target = fopen($output, 'xb');
            if ($source === false || $target === false) {
                if ($source !== false) {
                    gzclose($source);
                }
                if ($target !== false) {
                    fclose($target);
                }
                throw new RuntimeException('archive_io_failed');
            }
            chmod($output, 0600);
            try {
                while (! gzeof($source)) {
                    $chunk = gzread($source, self::CHUNK);
                    if ($chunk === false || ($chunk === '' && ! gzeof($source))) {
                        throw new RuntimeException('invalid_archive');
                    }
                    $this->write($target, $chunk);
                }
            } finally {
                gzclose($source);
                fclose($target);
            }
        } catch (\Throwable $error) {
            @unlink($output);
            throw $error;
        } finally {
            @unlink($compressed);
        }
    }

    private function key(?string $recoveryKey = null): string
    {
        $configured = $recoveryKey ?? config('app.key');
        if (! is_string($configured) || $configured === '') {
            throw new RuntimeException('app_key_missing');
        }
        $key = str_starts_with($configured, 'base64:') ? base64_decode(substr($configured, 7), true) : $configured;
        if ($key === false || $key === '') {
            throw new RuntimeException('app_key_invalid');
        }

        return hash_hkdf('sha256', $key, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, 'backup-manager-system-backup-v1');
    }

    private function readExactly($stream, int $length): string
    {
        $value = '';
        while (strlen($value) < $length) {
            $chunk = fread($stream, $length - strlen($value));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('invalid_archive');
            }
            $value .= $chunk;
        }

        return $value;
    }

    private function write($stream, string $bytes): void
    {
        $offset = 0;
        while ($offset < strlen($bytes)) {
            $written = fwrite($stream, substr($bytes, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('archive_io_failed');
            }
            $offset += $written;
        }
    }
}
