{{-- One set of days, drawn as each look tells it: a running total against the period before, or each day by itself. --}}
@php
    use Paymenter\Extensions\Others\PaywarrConsole\Figures;
    $bars = $line['bars']; $n = count($bars); $y = fn ($value, $top) => round(100 - $value / $top * 94, 2);
    // Level between payments and soft where money arrives.
    $path = function (array $points) { $d = ''; $last = null; foreach ($points as [$x, $v]) { $d .= $last === null ? "M$x $v" : ' C' . ($last[0] + .5) . " $last[1] " . ($last[0] + .5) . " $v $x $v"; $last = [$x, $v]; } return $d; };
    $now = $line['now']; $past = $ahead = $before = [];
    foreach ($bars as $i => $bar) {
        if ($i <= $now) { $past[] = [$i, $y($bar['run'], $line['peak'])]; $before[] = [$i, $y($bar['before'], $line['peak'])]; }
        if ($i >= $now) { $ahead[] = [$i, $y($bar['run'], $line['peak'])]; }
    }
@endphp
<div class="c-chart" data-c-chart style="--n: {{ $n }}; --now: {{ round(($now + .5) / $n, 4) }}; --at: {{ $y($bars[$now]['run'], $line['peak']) / 100 }}">
    @if ($look === 'nocturne')
        <svg viewBox="0 0 {{ $n - 1 }} 100" preserveAspectRatio="none" aria-hidden="true">
            <defs><linearGradient id="c-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" class="is-top"/><stop offset="1" class="is-end"/></linearGradient></defs>
            <path class="is-area" d="{{ $path($past) }} L{{ $now }} 100 L0 100Z"/><path class="is-before" d="{{ $path($before) }}"/><path class="is-ahead" d="{{ $path($ahead) }}"/><path class="is-past" pathLength="1" d="{{ $path($past) }}"/>
        </svg><i class="c-chart-dot" aria-hidden="true"></i>
    @else
        <div class="c-columns" aria-hidden="true">@foreach ($bars as $bar)<span class="is-{{ $bar['kind'] }} {{ $bar['sum'] > 0 ? '' : 'is-none' }}" style="--h: {{ round($bar['sum'] / $line['top'], 4) }}; --i: {{ $loop->index }}"></span>@endforeach</div>
    @endif
    <div class="c-hits">@foreach ($bars as $bar)<span data-day="{{ $bar['day']->translatedFormat('D j M') }}" data-sum="{{ Figures::money($bar['sum']) }}" data-run="{{ Figures::money($bar['run']) }}" data-y="{{ $y($bar['run'], $line['peak']) / 100 }}"></span>@endforeach</div>
    <p class="c-read" data-c-read data-total="{{ __('in all') }}" hidden></p>
    <p class="c-chart-axis" aria-hidden="true"><span>{{ $bars[0]['day']->translatedFormat('j M') }}</span><span>{{ __('Today') }}</span><span>{{ end($bars)['day']->translatedFormat('j M') }}</span></p>
</div>
