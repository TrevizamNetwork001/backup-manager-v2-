<?php

namespace App\Services;

use App\Models\Device;

class DeviceModelCatalog
{
    public function forForm(): array
    {
        $catalog = config('device_models') ?? require config_path('device_models.php');
        foreach (Device::VENDORS as $vendor) {
            $catalog[$vendor] ??= [];
            foreach ($catalog[$vendor] as &$groups) {
                $groups['known'] = [];
            }
            unset($groups);
        }

        $registered = Device::query()->whereNotNull('model')->where('model', '<>', '')
            ->distinct()->get(['vendor', 'model', 'device_kind', 'platform']);
        foreach ($registered as $device) {
            $vendor = Device::normalizeVendor($device->vendor);
            $model = trim($device->model);
            $kind = $device->device_kind === 'network' ? null : $device->device_kind;
            if (! in_array($kind, ['olt', 'switch', 'router', 'firewall'], true) && $device->platform === 'olt') {
                $kind = 'olt';
            }
            if (! isset($catalog[$vendor]) || ! in_array($kind, ['olt', 'switch', 'router', 'firewall'], true) || $model === '') {
                continue;
            }
            $catalog[$vendor][$kind] ??= ['current' => [], 'legacy' => [], 'known' => []];
            $groups = &$catalog[$vendor][$kind];
            $listed = array_merge($groups['current'], $groups['legacy'], $groups['known']);
            if (! in_array(mb_strtolower($model), array_map('mb_strtolower', $listed), true)) {
                $groups['known'][] = $model;
            }
            unset($groups);
        }
        foreach ($catalog as &$kinds) {
            foreach ($kinds as &$groups) {
                sort($groups['known'], SORT_NATURAL | SORT_FLAG_CASE);
            }
            unset($groups);
        }
        unset($kinds);

        return $catalog;
    }
}
