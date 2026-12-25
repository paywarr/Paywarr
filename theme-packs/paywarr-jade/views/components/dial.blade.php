@props(['big', 'say', 'left' => 1, 'of' => 1])
{{-- A ring with a mark for each day (at most 60): silver for what is left, the accent for today. --}}
@php($n = $of > 1 ? min(60, (int) $of) : 48)
@php($lit = (int) round($n * min(1, max(0, $left / max(1, $of)))))
<div {{ $attributes->class(['jd-dial', 'is-words' => mb_strlen((string) $big) > 3]) }} role="img" aria-label="{{ $big }} {{ $say }}">
    <svg viewBox="-100 -100 200 200" aria-hidden="true">
        @for($i = 0; $i < $n; $i++)
        @php($now = $of > 1 && $i === max(0, $n - $lit - 1))
        @php($turn = $i / $n * 2 * M_PI - M_PI / 2)
        <line @class(['is-now' => $now, 'is-on' => !$now && $i >= $n - $lit]) style="--jd-k: {{ $i }}" x1="{{ round(cos($turn) * ($now ? 74 : 79), 2) }}" y1="{{ round(sin($turn) * ($now ? 74 : 79), 2) }}" x2="{{ round(cos($turn) * 93, 2) }}" y2="{{ round(sin($turn) * 93, 2) }}" />
        @endfor
    </svg>
    <span class="jd-hub"><b>{{ $big }}</b><small>{{ $say }}</small></span>
</div>
