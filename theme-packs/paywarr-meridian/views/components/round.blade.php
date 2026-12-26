@props(['calendar'])
{{-- One paid period as a circle, from the top and clockwise: what is used, what is left and the period after it. --}}
<x-scrub round class="mr-sky mr-one" :label="$calendar['rows'][0]['name']" :says="$calendar['says']" :at="$calendar['today']" :table="false">
    <svg viewBox="0 0 500 500" fill="none" aria-hidden="true">
        <circle cx="250" cy="250" r="204" />
        @foreach($calendar['rows'][0]['bars'] as [$kind, $left, $width])
        <circle class="mr-arc is-{{ $kind }}" cx="250" cy="250" r="204" pathLength="100" stroke-dasharray="{{ $width }} 200" stroke-dashoffset="-{{ $left }}" />
        @endforeach
        <g class="mr-hand"><line x1="250" y1="30" x2="250" y2="62" /></g>
    </svg>
</x-scrub>
