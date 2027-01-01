{{-- A running total against the period before, and what is expected after today. --}}
@php
    use Paymenter\Extensions\Others\PaywarrConsole\Figures;
    use Paymenter\Extensions\Servers\Paywarr\Chart;
    $bars = $line['bars']; $n = count($bars); $y = fn ($value, $top) => round(100 - $value / $top * 94, 2);
    $now = $line['now']; $full = $line['peak'] / .94;
    $run = fn (string $key, int $from, int $to) => array_map(fn (int $i) => $i >= $from && $i <= $to ? $bars[$i][$key] : null, array_keys($bars));
    $past = $run('run', 0, $now);
@endphp
<div class="c-chart" data-c-chart style="--n: {{ $n }}; --now: {{ round(($now + .5) / $n, 4) }}; --at: {{ $y($bars[$now]['run'], $line['peak']) / 100 }}">
        <svg viewBox="0 0 {{ $n }} 100" preserveAspectRatio="none" aria-hidden="true">
            <defs><linearGradient id="c-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="is-top"/><stop offset="1" class="is-end"/></linearGradient></defs>
            <path class="is-area" d="{{ Chart::line($past, $full, true) }}"/><path class="is-before" d="{{ Chart::line($run('before', 0, $now), $full) }}"/><path class="is-ahead" d="{{ Chart::line($run('run', $now, $n - 1), $full) }}"/><path class="is-past" pathLength="1" d="{{ Chart::line($past, $full) }}"/>
        </svg><i class="c-chart-dot" aria-hidden="true"></i>
    <p class="c-chart-scale" aria-hidden="true"><span>{{ Figures::money($line['peak']) }}</span><span>{{ Figures::money($line['peak'] / 2) }}</span></p>
    <div class="c-hits">@foreach ($bars as $bar)<span data-day="{{ $bar['day']->translatedFormat('D j M') }}" data-sum="{{ Figures::money($bar['sum']) }}" data-run="{{ Figures::money($bar['run']) }}" data-y="{{ $y($bar['run'], $line['peak']) / 100 }}"></span>@endforeach</div>
    <p class="c-read" data-c-read data-total="{{ __('in all') }}" hidden></p>
    <p class="c-chart-axis" aria-hidden="true"><span>{{ $bars[0]['day']->translatedFormat('j M') }}</span><span>{{ __('Today') }}</span><span>{{ end($bars)['day']->translatedFormat('j M') }}</span></p>
</div>
