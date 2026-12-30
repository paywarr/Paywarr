@props(['calendar'])
{{-- The period day by day: white is paid for, the outline is after it. One long period keeps its twelve parts (x-days). --}}
@php($row = $calendar['rows'][0])
@php($kind = fn (int $day): string => match (true) {
    $day === $row['end'] => 'end',
    $day > $row['end'] => $row['late'] && $day < ($row['stops'] ?? $day) ? 'late' : 'then',
    $day < 0 => 'was',
    default => 'left',
})
<x-scrub class="cr-wall-in" :label="$row['name']" :says="$calendar['says']" :at="$calendar['today']" :cols="10">
    <div class="cr-wall" aria-hidden="true">@foreach($calendar['says'] as $i => $say)<i class="is-{{ $kind($i - $calendar['today']) }}{{ $i === $calendar['today'] ? ' is-today' : '' }}" x-bind:class="at === {{ $i }} && 'is-read'">{{ now()->startOfDay()->addDays($i - $calendar['today'])->day }}</i>@endforeach</div>
</x-scrub>
