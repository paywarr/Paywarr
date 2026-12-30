@props(['left', 'of', 'text'])
{{-- A meter with a needle: how much is left of the whole. Lit up to the needle; the words under it say the same. --}}
@php($part = max(0, min(1, $left / max(1, $of))))
<div class="jd-meter" role="img" aria-label="{{ $text }}" style="--jd-g: {{ round(-58 + 116 * $part, 1) }}deg">
    <svg viewBox="0 0 210 104" aria-hidden="true">
        @for($i = 0; $i <= 20; $i++)
        @php($a = deg2rad(-58 + 5.8 * $i))
        @php($r = $i % 5 ? 76 : 70)
        <line @class(['is-on' => $i / 20 <= $part]) x1="{{ round(105 + $r * sin($a), 1) }}" y1="{{ round(104 - $r * cos($a), 1) }}" x2="{{ round(105 + 84 * sin($a), 1) }}" y2="{{ round(104 - 84 * cos($a), 1) }}" />
        @endfor
        <line class="jd-needle" x1="105" y1="72" x2="105" y2="27" />
    </svg>
    <b aria-hidden="true">{{ $text }}</b>
</div>
