@props(['vendor' => null, 'fallback' => '—'])
@php
    $name = trim((string) $vendor) ?: $fallback;
    $key = mb_strtolower(trim((string) $vendor));
    $logos = [
        'a10 networks' => 'a10.png',
        'c-data' => 'c-data.ico',
        'cisco' => 'cisco.svg',
        'fiberhome' => 'fiberhome.ico',
        'hillstone' => 'hillstone.png',
        'huawei' => 'huawei.svg',
        'intelbras' => 'intelbras.png',
        'juniper' => 'juniper.svg',
        'mikrotik' => 'mikrotik.svg',
        'parks' => 'parks.png',
        'vsol' => 'vsol.png',
        'zte' => 'zte.svg',
    ];
    $initials = ['datacom' => 'DC'];
    $logo = $logos[$key] ?? null;
    $mark = $initials[$key] ?? ($vendor ? mb_strtoupper(mb_substr($name, 0, 2)) : '?');
@endphp
<span {{ $attributes->class(['vendor-cell']) }}>
    @if($logo)
        <span class="vendor-cell__mark vendor-cell__mark--logo" aria-hidden="true">
            <img src="{{ asset('assets/vendor-logos/'.$logo) }}" alt="" width="22" height="22" loading="lazy" decoding="async">
        </span>
    @else
        <span class="vendor-cell__mark vendor-cell__mark--initials" aria-hidden="true">{{ $mark }}</span>
    @endif
    <span class="vendor-cell__name" title="{{ $name }}">{{ $name }}</span>
</span>
