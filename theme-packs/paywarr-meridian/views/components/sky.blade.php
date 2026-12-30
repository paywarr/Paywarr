@props(['calendar'])
{{-- The days ahead as a circle: straight up is today, and each ring runs clockwise as far as that service is paid.
    One without an end is a closed ring; when none has an end there are no days to move along, only how many run. --}}
@php($rows = array_slice(array_values(array_filter($calendar['rows'], fn ($row) => !$row['late'] || ($row['stops'] ?? -1) >= 0)), 0, 5))
@php($says = array_slice($calendar['says'], $calendar['today']))
@php($n = count($says))
@php($step = $n > 60 ? 14 : 7)
@if($rows && !array_filter($rows, fn ($row) => $row['end'] !== null))
<div class="mr-sky is-still">
    <div class="pw-scrub-top"><p class="pw-scrub-says"><b>{{ count($calendar['rows']) }}{{ $calendar['more'] ? '+' : '' }}</b> <span>{{ __('dashboard.active_services') }}</span></p></div>
    <svg viewBox="0 0 500 500" fill="none" aria-hidden="true">@foreach($rows as $row)<circle class="mr-arc is-open" data-ring="{{ $loop->index % 4 }}" cx="250" cy="250" r="{{ 204 - $loop->index * 22 }}" pathLength="100" stroke-dasharray="100 200" />@endforeach</svg>
</div>
@elseif($rows)
<x-scrub round class="mr-sky" :label="__('paywarr-theme::overview.renewals')" :$says :table="false">
    <svg viewBox="0 0 500 500" fill="none" aria-hidden="true">
        @for($day = 0; $day < $n * .94; $day += $step)
        @php([$x, $y] = [sin(2 * M_PI * $day / $n), -cos(2 * M_PI * $day / $n)])
        <line x1="{{ round(250 + 219 * $x, 1) }}" y1="{{ round(250 + 219 * $y, 1) }}" x2="{{ round(250 + 226 * $x, 1) }}" y2="{{ round(250 + 226 * $y, 1) }}" />
        <text x="{{ round(250 + 238 * $x, 1) }}" y="{{ round(254 + 238 * $y, 1) }}" text-anchor="{{ abs($x) < .3 ? 'middle' : ($x > 0 ? 'start' : 'end') }}">{{ $day ? now()->addDays($day)->isoFormat('D MMM') : Str::ucfirst(__('paywarr-theme::overview.calendar.today')) }}</text>
        @endfor
        @foreach($rows as $row)
        <circle cx="250" cy="250" r="{{ 204 - $loop->index * 22 }}" />
        <circle @class(['mr-arc', 'is-late' => $row['late'], 'is-open' => $row['end'] === null]) data-ring="{{ $loop->index % 4 }}" cx="250" cy="250" r="{{ 204 - $loop->index * 22 }}" pathLength="100" stroke-dasharray="{{ $row['end'] === null ? 100 : round(max(.4, min(99.6, 100 * ($row['late'] ? $row['stops'] : $row['end']) / $n)), 2) }} 200" />
        @endforeach
        <g class="mr-hand"><line x1="250" y1="40" x2="250" y2="{{ 60 + count($rows) * 22 }}" /><circle cx="250" cy="40" r="5" /></g>
    </svg>
</x-scrub>
@endif
