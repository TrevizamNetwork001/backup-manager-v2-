<?php

namespace App\Services;

use App\Models\BackupArtifact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use ZipArchive;

class ZteBackupBundle
{
    public const AUXILIARY_PATCH_OAM_FILENAME = 'cfg_patchcfgforoam.txt';

    private const FILENAMES = ['patch.cfg', 'startrun.dat', 'startrun.sav'];

    public function isFtpOlt(BackupArtifact $artifact): bool
    {
        $artifact->loadMissing(['device', 'backupExecution']);

        return $artifact->status === 'available'
            && strtolower(trim((string) $artifact->device?->vendor)) === 'zte'
            && $artifact->device?->platform === 'olt'
            && $artifact->backupExecution?->origin === 'ftp_received'
            && $artifact->backupExecution->received_at !== null;
    }

    /**
     * @param  Collection<int, object>  $candidates
     * @return Collection<int, array{member_ids: array<int, int>, size_bytes: int, filenames: array<int, string>}>
     */
    public function listingBundles(Collection $candidates): Collection
    {
        $bundles = collect();
        foreach ($candidates->groupBy('device_id') as $deviceCandidates) {
            $ordered = $deviceCandidates->sortBy('received_at')->values();
            foreach ($ordered as $index => $candidate) {
                if (strtolower($candidate->original_filename) !== 'patch.cfg') {
                    continue;
                }

                $timestamp = CarbonImmutable::parse($candidate->received_at, 'UTC')->timestamp;
                $nearby = collect([$candidate]);
                for ($position = $index - 1; $position >= 0; $position--) {
                    $other = $ordered[$position];
                    if ($timestamp - CarbonImmutable::parse($other->received_at, 'UTC')->timestamp > 300) {
                        break;
                    }
                    $nearby->push($other);
                }
                for ($position = $index + 1; $position < $ordered->count(); $position++) {
                    $other = $ordered[$position];
                    if (CarbonImmutable::parse($other->received_at, 'UTC')->timestamp - $timestamp > 300) {
                        break;
                    }
                    $nearby->push($other);
                }

                if ($nearby->count() === 3 && $nearby->pluck('original_filename')->sort()->values()->all() === self::FILENAMES
                    && $nearby->pluck('ftp_account_id')->unique()->count() === 1) {
                    $bundles->put($candidate->id, [
                        'member_ids' => $nearby->where('id', '!=', $candidate->id)->pluck('id')->all(),
                        'size_bytes' => (int) $nearby->sum('size_bytes'),
                        'filenames' => $nearby->pluck('original_filename')->sort()->values()->all(),
                    ]);
                }
            }
        }

        return $bundles;
    }

    /**
     * Group C3xx trios; C6xx/Titan sends remain one item per received file.
     *
     * @param  Collection<int, object>  $receipts  Newest first.
     * @return Collection<int, array{received_at:string, files:Collection<int, object>, stored:bool}>
     */
    public function receiptGroups(Collection $receipts, bool $singleFilePerSend = false): Collection
    {
        $receipts = $receipts->reject(fn ($receipt) => $receipt->status === 'quarantined'
            && $receipt->error_code === 'invalid_file'
            && strtolower((string) $receipt->original_filename) === self::AUXILIARY_PATCH_OAM_FILENAME);

        if ($singleFilePerSend) {
            return $receipts->map(fn ($receipt) => [
                'received_at' => $receipt->received_at,
                'files' => collect([$receipt]),
                'stored' => $receipt->status === 'stored',
            ])->values();
        }

        $groups = collect();
        $current = collect();
        $finish = function () use (&$current, $groups): void {
            if ($current->isEmpty()) {
                return;
            }
            $groups->push([
                'received_at' => $current->first()->received_at,
                'files' => $current,
                'stored' => $current->every(fn ($file) => $file->status === 'stored'),
            ]);
            $current = collect();
        };

        foreach ($receipts as $receipt) {
            $name = strtolower((string) $receipt->original_filename);
            if (! in_array($name, self::FILENAMES, true)) {
                $groups->push([
                    'received_at' => $receipt->received_at,
                    'files' => collect([$receipt]),
                    'stored' => $receipt->status === 'stored',
                ]);

                continue;
            }

            $first = $current->first();
            if ($first && (
                $current->contains(fn ($file) => strtolower((string) $file->original_filename) === $name) ||
                abs(CarbonImmutable::parse($first->received_at, 'UTC')->diffInSeconds(
                    CarbonImmutable::parse($receipt->received_at, 'UTC'))) > 300
            )) {
                $finish();
            }
            $current->push($receipt);
            if ($current->count() === 3) {
                $finish();
            }
        }
        $finish();

        return $groups->sortByDesc('received_at')->values();
    }

    /** @return Collection<int, BackupArtifact> */
    public function members(BackupArtifact $artifact): Collection
    {
        if (! $this->isFtpOlt($artifact) || ! in_array(strtolower($artifact->original_filename), self::FILENAMES, true)) {
            return collect();
        }
        $execution = $artifact->backupExecution;

        $members = BackupArtifact::query()->where('device_id', $artifact->device_id)->where('status', 'available')
            ->whereIn('original_filename', self::FILENAMES)
            ->whereHas('backupExecution', fn ($query) => $query->where('origin', 'ftp_received')
                ->whereBetween('received_at', [$execution->received_at->copy()->subMinutes(5), $execution->received_at->copy()->addMinutes(5)]))
            ->with('backupExecution')->orderBy('id')->get();

        return $members->count() === 3 && $members->contains('id', $artifact->id)
            && $members->pluck('original_filename')->sort()->values()->all() === self::FILENAMES
            && $members->pluck('backupExecution.ftp_account_id')->unique()->count() === 1
            ? $members : collect();
    }

    /** @param Collection<int, BackupArtifact> $members */
    public function archive(Collection $members, ArtifactStorage $storage): ?string
    {
        if (! in_array($members->count(), [1, 3], true)) {
            return null;
        }
        $temporary = tempnam(sys_get_temp_dir(), 'zte-bundle-');
        if ($temporary === false) {
            return null;
        }
        $zip = new ZipArchive;
        if ($zip->open($temporary, ZipArchive::OVERWRITE) !== true) {
            @unlink($temporary);

            return null;
        }
        $valid = true;
        foreach ($members as $member) {
            $check = $storage->verify($member);
            if ($check['result'] !== 'valid' || ! $zip->addFile($check['path'], $member->original_filename)) {
                $valid = false;
                break;
            }
        }
        $closed = $zip->close();
        if (! $valid || ! $closed) {
            @unlink($temporary);

            return null;
        }

        return $temporary;
    }

    public function filename(BackupArtifact $artifact): string
    {
        $device = trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $artifact->device?->name), '-');

        return ($device ?: 'OLT-ZTE').'-'.app(InstanceTimezone::class)->format($artifact->backupExecution->received_at, 'Ymd-His').'.zip';
    }
}
