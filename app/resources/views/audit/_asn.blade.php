@if($geo['asn'])
    <span class="audit-geo-asn">AS{{ $geo['asn'] }}@if($geo['organization']) · {{ $geo['organization'] }}@endif</span>
@else
    <span class="audit-geo-asn">—</span>
@endif
