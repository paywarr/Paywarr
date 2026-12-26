@props(['calendar'])
{{-- The days of one service, read one by one: punched when used, a ring while paid for, faint after that. --}}
@php($row = $calendar['rows'][0])
<x-scrub style="max-width: {{ $calendar['days'] * 28 }}px" :label="$row['name']" :says="$calendar['says']" :at="$calendar['today']"><span @class(['em-band', 'is-long' => $calendar['days'] > 100]) aria-hidden="true">@for($i = 0; $i < $calendar['days']; $i++)@php($at = $i - $calendar['today'])<i @class([match (true) { $at === 0 => 'is-now', $row['late'] && $at >= $row['end'] && $at <= ($row['stops'] ?? $row['end']) => 'is-late', $at >= $row['end'] => 'is-next', $at < 0 => 'is-used', default => 'is-left' }, 'is-end' => $at === $row['end'] && $at !== 0]) x-bind:class="at === {{ $i }} && 'is-read'"></i>@endfor</span></x-scrub>
