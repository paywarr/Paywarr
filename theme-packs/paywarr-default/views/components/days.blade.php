@props(['calendar', 'slim' => false])
{{-- One subscription's days: what is used, what is left, and what comes when nobody pays. $calendar: data/calendar.php with one service. --}}
@php($row = $calendar['rows'][0])
@php($c = 'paywarr-theme::overview.calendar.')
@if($row['end'] !== null)
<x-scrub class="pd-days" :label="$row['name']" :says="$calendar['says']" :at="$calendar['today']">
    <div class="pd-band" aria-hidden="true">
        @foreach($row['bars'] as [$kind, $left, $width])<i class="is-{{ $kind }}" style="left: {{ $left }}%; width: {{ $width }}%"></i>@endforeach
        <i class="pw-needle"></i>
    </div>
</x-scrub>
@endif
