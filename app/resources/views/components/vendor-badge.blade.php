@props(['vendor' => null, 'fallback' => '—'])
@php
    $name = trim((string) $vendor) ?: $fallback;
    $key = mb_strtolower(trim((string) $vendor));
    $logos = ['huawei' => 'huawei.svg', 'mikrotik' => 'mikrotik.svg'];
    $initials = ['a10 networks' => 'A10', 'fiberhome' => 'FH', 'vsol' => 'VS'];
    $logo = $logos[$key] ?? null;
    $mark = $initials[$key] ?? ($vendor ? mb_strtoupper(mb_substr($name, 0, 2)) : '?');
@endphp
<span {{ $attributes->class(['vendor-cell']) }}>
    <span class="vendor-cell__name" title="{{ $name }}">{{ $name }}</span>
    @if($logo)
        <span class="vendor-cell__mark vendor-cell__mark--logo" aria-hidden="true">
            <img src="{{ asset('assets/vendor-logos/'.$logo) }}" alt="" width="22" height="22" loading="lazy" decoding="async">
        </span>
    @else
        <span class="vendor-cell__mark vendor-cell__mark--initials" aria-hidden="true">{{ $mark }}</span>
    @endif
</span>
