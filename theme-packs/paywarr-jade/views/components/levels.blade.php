@props(['row'])
{{-- The period that is paid for as levels: how much of it is left on each day. The field sends nothing; script.js reads a day aloud with it. --}}
@php($o = 'paywarr-theme::overview.')
@php($span = max((int) $row['length'], (int) $row['days'], 1))
@php($n = min(60, $span))
@php($now = min($n - 1, (int) floor(($span - $row['days']) / $span * $n)))
@php($first = now()->startOfDay()->subDays($span - $row['days']))
@php($left = fn (int $i): int => $i === $now ? (int) $row['days'] : $span - (int) round($i * $span / $n))
@php($say = fn (int $i): string => $first->copy()->addDays($span - $left($i))->isoFormat('D MMMM') . ': ' . ($left($i) === 1 ? __($o . 'time.left_one') : __($o . 'time.left', ['count' => $left($i)])))
<div class="jd-instr" style="--jd-n: {{ $n }}; --jd-at: {{ ($now + .5) / $n * 100 }}" data-jd-days="{{ json_encode(array_map($say, range(0, $n - 1))) }}">
    <div class="jd-levels">
        @for($i = 0; $i < $n; $i++)<i @class(['is-now' => $i === $now, 'is-next' => $i > $now]) style="--jd-v: {{ round(max(.04, $left($i) / $span), 3) }}; --jd-k: {{ $i }}"></i>@endfor
        <input type="range" min="0" max="{{ $n - 1 }}" value="{{ $now }}" autocomplete="off" aria-label="{{ $row['title'] }}, {{ __($o . 'time.day') }}" aria-valuetext="{{ $say($now) }}">
        <span class="jd-tip" aria-hidden="true"></span>
    </div>
    <div class="jd-axis" aria-hidden="true"><i class="jd-car"></i><span>{{ $first->isoFormat('D MMM') }}</span><span>{{ $first->copy()->addDays($span)->isoFormat('D MMM') }}</span></div>
</div>
