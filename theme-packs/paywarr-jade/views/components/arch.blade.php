@props(['big', 'say', 'part' => 0])
{{-- A half gauge: lit as far as the words under it say, 0 to 1. --}}
<div class="jd-arch">
    <svg viewBox="-100 -100 200 104" aria-hidden="true">
        @for($i = 0; $i <= 30; $i++)
        @php($turn = M_PI + $i / 30 * M_PI)
        @php($in = $i % 10 ? 88 : 80)
        <line @class(['is-on' => $part > 0 && $i <= round(30 * min(1, $part))]) x1="{{ round(cos($turn) * $in, 2) }}" y1="{{ round(sin($turn) * $in, 2) }}" x2="{{ round(cos($turn) * 97, 2) }}" y2="{{ round(sin($turn) * 97, 2) }}" />
        @endfor
    </svg>
    <p><b>{{ $big }}</b><small>{{ $say }}</small></p>
</div>
