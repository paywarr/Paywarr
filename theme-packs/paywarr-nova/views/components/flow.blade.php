@props(['bars', 'end', 'span', 'now' => null])
{{-- A paid period as a stream that narrows until it is paid again. bars: [kind, left, width] in per cent; end: where the period ends, span: how long it is. --}}
@php($half = fn (float $x, string $kind): float => round(4 + 44 * max(0, min(1, $kind === 'next' ? 1 - ($x - $end) / $span : ($end - $x) / $span)), 2))
<span {{ $attributes->class('nv-flow') }} aria-hidden="true">
    <svg viewBox="0 0 100 100" preserveAspectRatio="none">@foreach($bars as [$kind, $left, $width])@php([$a, $b] = [$half($left, $kind), $half($left + $width, $kind)])<path class="is-{{ $kind }}" d="M{{ $left }} {{ 50 - $a }}L{{ $left + $width }} {{ 50 - $b }}V{{ 50 + $b }}L{{ $left }} {{ 50 + $a }}Z" />@endforeach</svg>
    <i @if($now !== null) style="left: {{ $now }}%" @endif></i>
</span>
