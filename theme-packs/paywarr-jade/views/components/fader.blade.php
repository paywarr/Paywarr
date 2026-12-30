@props(['calendar'])
{{-- The period as a slot, and the day you look at as the cap that slides in it. --}}
@php($row = $calendar['rows'][0])
<x-scrub class="jd-fade" :label="$row['name']" :says="$calendar['says']" :at="$calendar['today']">
    <div class="jd-glide" aria-hidden="true">
        <span class="jd-groove">@foreach($row['bars'] as [$kind, $left, $width])<i class="is-{{ $kind }}" style="left: {{ $left }}%; width: {{ $width }}%"></i>@endforeach</span>
        <i class="jd-cap"></i>
    </div>
</x-scrub>
