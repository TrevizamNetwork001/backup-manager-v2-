<?php

namespace App\Services;

use App\Models\BackupArtifact;
use Illuminate\Support\Collection;
use Symfony\Component\Process\Process;
use ZipArchive;

class ConfigurationVersions
{
    private const MAX_TEXT_BYTES = 2 * 1024 * 1024;

    public function __construct(private ArtifactStorage $storage, private A10ConfigurationViewer $a10Viewer) {}

    /** @return Collection<int, array{artifact: BackupArtifact, last_at: mixed}> */
    public function forArtifact(BackupArtifact $selected): Collection
    {
        $query = BackupArtifact::query()
            ->where('device_id', $selected->device_id)
            ->where('backup_policy_id', $selected->backup_policy_id)
            ->where('type', $selected->type)->where('status', 'available')
            ->whereHas('backupExecution', fn ($query) => $query->where('status', 'succeeded'))
            ->when(! $selected->isTemporaryFtpUpload(), fn ($query) => $query->whereRaw('LOWER(original_filename) NOT LIKE ?', ['.pureftpd-upload.%']));

        if ($this->isZteTrioFile($selected)) {
            $query->whereRaw('LOWER(original_filename) = ?', [strtolower($selected->original_filename)]);
        } else {
            $query->whereRaw('LOWER(original_filename) '.($this->isDatabaseFile($selected) ? 'LIKE' : 'NOT LIKE').' ?', ['%.dat']);
        }

        $artifacts = $query->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();

        return $artifacts->map(fn (BackupArtifact $artifact): array => [
            'artifact' => $artifact,
            'last_at' => $artifact->created_at,
        ]);
    }

    public function isDatabaseFile(BackupArtifact $artifact): bool
    {
        return str_ends_with(strtolower((string) $artifact->original_filename), '.dat')
            && ! $this->isZteTrioFile($artifact);
    }

    private function isZteTrioFile(BackupArtifact $artifact): bool
    {
        return mb_strtolower(trim((string) $artifact->device?->vendor)) === 'zte'
            && $artifact->device?->platform === 'olt'
            && in_array(strtolower((string) $artifact->original_filename), ['patch.cfg', 'startrun.dat', 'startrun.sav'], true);
    }

    public function latestTextArtifact(BackupArtifact $artifact): ?BackupArtifact
    {
        return BackupArtifact::query()
            ->where('device_id', $artifact->device_id)
            ->where('backup_policy_id', $artifact->backup_policy_id)
            ->where('type', 'config')->where('status', 'available')
            ->whereHas('backupExecution', fn ($query) => $query->where('status', 'succeeded'))
            ->where('size_bytes', '<=', self::MAX_TEXT_BYTES)
            ->where(function ($query): void {
                foreach (['%.txt', '%.cfg', '%.rsc', '%.zip'] as $extension) {
                    $query->orWhereRaw('LOWER(original_filename) LIKE ?', [$extension]);
                }
            })
            ->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    public function diff(BackupArtifact $old, BackupArtifact $new): ?array
    {
        $before = $this->text($old);
        $after = $this->text($new);
        if ($before === null || $after === null) {
            return null;
        }
        $comparisonBefore = $before;
        $comparisonAfter = $after;
        if ($old->device_id === $new->device_id) {
            $vendor = mb_strtolower(trim((string) $new->device?->vendor));
            if ($vendor === 'mikrotik') {
                $comparisonBefore = $this->withoutMikrotikExportTime($before);
                $comparisonAfter = $this->withoutMikrotikExportTime($after);
            } elseif ($vendor === 'fiberhome') {
                $comparisonBefore = $this->withoutFiberhomeGeneratedTimes($before);
                $comparisonAfter = $this->withoutFiberhomeGeneratedTimes($after);
            } elseif ($vendor === 'zte' && $new->device?->platform === 'olt') {
                $comparisonBefore = $this->withoutZteGeneratedTimes($before);
                $comparisonAfter = $this->withoutZteGeneratedTimes($after);
            }
        }
        if ($comparisonBefore === $comparisonAfter) {
            return ['changed' => false, 'text' => '', 'before' => $before, 'after' => $after,
                'ignored_capture_timestamp' => $before !== $after];
        }

        $first = tempnam(sys_get_temp_dir(), 'bm-before-');
        $second = tempnam(sys_get_temp_dir(), 'bm-after-');
        if ($first === false || $second === false) {
            if ($first !== false) {
                @unlink($first);
            }
            if ($second !== false) {
                @unlink($second);
            }
            throw new \RuntimeException('Não foi possível preparar a comparação.');
        }
        try {
            chmod($first, 0600);
            chmod($second, 0600);
            file_put_contents($first, $comparisonBefore);
            file_put_contents($second, $comparisonAfter);
            $process = new Process(['diff', '-u', '--label', 'Versão anterior', '--label', 'Versão atual', $first, $second]);
            $process->setTimeout(15);
            $process->run();
            if ($process->getExitCode() !== 1) {
                throw new \RuntimeException('Falha ao comparar as configurações.');
            }
            $output = $process->getOutput();

            return ['changed' => true, 'text' => mb_strcut($output, 0, 200000), 'before' => $before, 'after' => $after,
                'truncated' => strlen($output) > 200000];
        } finally {
            @unlink($first);
            @unlink($second);
        }
    }

    private function withoutMikrotikExportTime(string $content): string
    {
        return preg_replace('/\A# (?:\d{4}-\d{2}-\d{2}|[A-Za-z]{3}\/\d{1,2}\/\d{4}) \d{2}:\d{2}:\d{2}(?= by RouterOS\b)/', '# [horário da captura]', $content, 1) ?? $content;
    }

    private function withoutFiberhomeGeneratedTimes(string $content): string
    {
        $normalized = preg_replace(
            [
                '/^!complieTime:[A-Za-z]{3} \d{1,2} \d{4} \d{2}:\d{2}:\d{2}$/mi',
                '/^!@@@@save time:\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/mi',
            ],
            ['!complieTime:[horário da captura]', '!@@@@save time:[horário da captura]'],
            $content
        ) ?? $content;

        return rtrim($normalized, "\n")."\n";
    }

    private function withoutZteGeneratedTimes(string $content): string
    {
        return preg_replace(
            [
                '/^(\+\+configsave[ \t]+\d+)[ \t]+\d{2}:\d{2}:\d{2}[ \t]+(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)[ \t]+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[ \t]+\d{1,2}[ \t]+\d{4}$/mi',
                '/^(timestamp_write:)[ \t]*\d{2}:\d{2}:\d{2}[ \t]+(?:\d{1,2}\/\d{1,2}\/\d{4}|[A-Za-z]{3}[ \t]+\d{1,2}[ \t]+\d{4})$/mi',
            ],
            ['$1 [horário da captura]', '$1 [horário da captura]'],
            $content
        ) ?? $content;
    }

    private function text(BackupArtifact $artifact): ?string
    {
        if ($this->isDatabaseFile($artifact)) {
            return null;
        }
        if ($artifact->type === 'binary' && $artifact->backupPolicy?->method === 'a10_system') {
            return $this->a10Viewer->read($artifact, 'pri');
        }
        if ($artifact->type !== 'config' || $artifact->status !== 'available' || $artifact->size_bytes > self::MAX_TEXT_BYTES) {
            return null;
        }
        $check = $this->storage->verify($artifact);
        if ($check['result'] !== 'valid') {
            return null;
        }
        $path = $check['path'];
        if (str_ends_with(strtolower((string) $artifact->original_filename), '.zip')) {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::RDONLY) === true) {
                try {
                    $candidate = null;
                    $isZteOlt = mb_strtolower(trim((string) $artifact->device?->vendor)) === 'zte'
                        && $artifact->device?->platform === 'olt';
                    for ($index = 0; $index < $zip->numFiles; $index++) {
                        $stat = $zip->statIndex($index);
                        if (! $stat || ! (preg_match('/\.cfg\z/i', $stat['name']) ||
                            ($isZteOlt && strcasecmp($stat['name'], 'startrun_tmp.dat') === 0)) ||
                            str_contains($stat['name'], '..') || str_starts_with($stat['name'], '/') ||
                            $stat['size'] > self::MAX_TEXT_BYTES) {
                            continue;
                        }
                        if ($candidate !== null) {
                            return null;
                        }
                        $candidate = $index;
                    }
                    if ($candidate === null) {
                        return null;
                    }
                    $value = $zip->getFromIndex($candidate, self::MAX_TEXT_BYTES + 1);
                    if (is_string($value) && strlen($value) > self::MAX_TEXT_BYTES) {
                        return null;
                    }
                    // Huawei VRP may terminate vrpcfg.cfg with one NUL byte.
                    // Ignore only that terminator for display and comparison;
                    // the stored ZIP and its integrity hash remain untouched.
                    if (is_string($value) && str_ends_with($value, "\0")) {
                        $value = substr($value, 0, -1);
                    }
                } finally {
                    $zip->close();
                }
            } else {
                // Alguns dispositivos enviam texto puro com extensão .zip.
                $value = file_get_contents($path);
            }
        } else {
            $value = file_get_contents($path);
        }
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            return null;
        }

        return str_replace(["\r\n", "\r"], "\n", $value);
    }
}
