<?php

namespace App\Services;

use App\Models\BackupArtifact;
use Illuminate\Support\Collection;
use ZipArchive;

class HuaweiBackupBundle
{
    /** @return array{kind:string,host:string,date:string}|null */
    private function identity(BackupArtifact $artifact): ?array
    {
        $artifact->loadMissing(['device', 'backupExecution']);
        if ($artifact->status !== 'available' || strtolower(trim((string) $artifact->device?->vendor)) !== 'huawei'
            || $artifact->device?->platform !== 'olt' || $artifact->backupExecution?->origin !== 'ftp_received'
            || ! preg_match('/\A(CONFIGURATION|DB)_(.+)-(\d{4}-\d{2}-\d{2})-\d{6}-[A-Za-z0-9]+\.(txt|dat)\z/i',
                $artifact->original_filename, $matches)) {
            return null;
        }
        $kind = strtoupper($matches[1]);
        if (($kind === 'CONFIGURATION' && strtolower($matches[4]) !== 'txt')
            || ($kind === 'DB' && strtolower($matches[4]) !== 'dat')) {
            return null;
        }

        return ['kind' => $kind, 'host' => $matches[2], 'date' => $matches[3]];
    }

    public function isPart(BackupArtifact $artifact): bool
    {
        return $this->identity($artifact) !== null;
    }

    /** @return Collection<int, BackupArtifact> */
    public function members(BackupArtifact $artifact): Collection
    {
        $identity = $this->identity($artifact);
        if ($identity === null) {
            return collect();
        }
        $members = BackupArtifact::query()->where('device_id', $artifact->device_id)->where('status', 'available')
            ->where('original_filename', 'like', '%-'.$identity['date'].'-%')
            ->whereHas('backupExecution', fn ($query) => $query->where('origin', 'ftp_received'))
            ->with(['device', 'backupExecution'])->orderBy('id')->get()
            ->filter(function (BackupArtifact $candidate) use ($identity): bool {
                $other = $this->identity($candidate);

                return $other !== null && $other['host'] === $identity['host'] && $other['date'] === $identity['date'];
            })->values();

        return $members->count() === 2 && $members->contains('id', $artifact->id)
            && $members->map(fn ($member) => $this->identity($member)['kind'])->sort()->values()->all() === ['CONFIGURATION', 'DB']
            && $members->pluck('backupExecution.ftp_account_id')->unique()->count() === 1
            ? $members : collect();
    }

    /** @param Collection<int, BackupArtifact> $members */
    public function archive(Collection $members, ArtifactStorage $storage): ?string
    {
        if ($members->count() !== 2) {
            return null;
        }
        $temporary = tempnam(sys_get_temp_dir(), 'huawei-bundle-');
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

        return ($device ?: 'OLT-Huawei').'-'.$this->identity($artifact)['date'].'.zip';
    }
}
