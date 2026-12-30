{{-- What the member has paid, month by month: recorded payments only. The list is the graph, so it reads the same without the drawing. --}}
@php($paid = (require base_path('themes/paywarr/data/payments.php'))())
@php($o = 'paywarr-theme::overview.')
<section class="nv-pane nv-spent" aria-labelledby="nv-spent">
    <header><h2 id="nv-spent">{{ __($o . 'paid') }}</h2></header>
    @if($paid)
    @php($top = max(1, max(array_column($paid['months'], 'amount'))))
    @php($spots = array_map(fn ($month, $at) => [($at + .5) / 12 * 600, 118 - max(0, $month['amount']) / $top * 108], $paid['months'], array_keys($paid['months'])))
    @php($line = 'M0 ' . round($spots[0][1], 1) . ' L' . round($spots[0][0], 1) . ' ' . round($spots[0][1], 1))
    @foreach($spots as $at => $spot)
    @if($at)@php($half = ($spots[$at - 1][0] + $spot[0]) / 2)@php($line .= sprintf(' C%.1f %.1f %.1f %.1f %.1f %.1f', $half, $spots[$at - 1][1], $half, $spot[1], $spot[0], $spot[1]))@endif
    @endforeach
    @php($line .= sprintf(' L600 %.1f', $spots[11][1]))
    <p class="nv-figure"><b>{{ $paid['total'] }}</b> <span>{{ __($o . 'paid_year') }}</span></p>
    <div class="nv-plot">
        <svg viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="nv-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" /><stop offset="1" /></linearGradient></defs><path class="nv-area" d="{{ $line }} L600 120 L0 120 Z" fill="url(#nv-fill)" /><path class="nv-curve" d="{{ $line }}" /></svg>
        <ol>@foreach($paid['months'] as $at => $month)<li tabindex="0" style="--nv-y: {{ round($spots[$at][1] / 1.2, 1) }}%"><b>{{ $month['text'] }}</b><span>{{ $month['name'] }}</span></li>@endforeach</ol>
    </div>
    @else
    <p class="nv-mut">{{ __($o . 'none_paid') }}</p>
    @endif
</section>
