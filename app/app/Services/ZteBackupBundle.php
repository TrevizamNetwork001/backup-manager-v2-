<?php

namespace App\Services;

use App\Models\BackupArtifact;
use Illuminate\Support\Collection;
use ZipArchive;

class ZteBackupBundle
{
    private const FILENAMES = ['patch.cfg', 'startrun.dat', 'startrun.sav'];

    /** @return Collection<int, BackupArtifact> */
    public function members(BackupArtifact $artifact): Collection
    {
        $artifact->loadMissing(['device', 'backupExecution']);
        $execution = $artifact->backupExecution;
        if ($artifact->status !== 'available' || strtolower(trim((string) $artifact->device?->vendor)) !== 'zte'
            || $artifact->device?->platform !== 'olt' || $execution?->origin !== 'ftp_received'
            || ! in_array(strtolower($artifact->original_filename), self::FILENAMES, true) || ! $execution->received_at) {
            return collect();
        }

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
        if ($members->count() !== 3) {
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

        return ($device ?: 'OLT-ZTE').'-'.$artifact->backupExecution->received_at->format('Ymd-His').'.zip';
    }
}
