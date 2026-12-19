{{-- A film reel in a sunburst, as on the ceiling of a picture palace. Decoration only. --}}
<svg {{ $attributes->merge(['class' => 'pp-engraving']) }} viewBox="-100 -100 200 200" fill="none" stroke="currentColor" aria-hidden="true">
    @foreach(range(0, 350, 10) as $turn)<path d="M0-66V-98M-3-66l-5-28M3-66l5-28" transform="rotate({{ $turn }})" />@endforeach
    <circle r="99" /><circle r="63" /><circle r="60" /><circle r="11" /><circle r="4" />
    @foreach(range(0, 300, 60) as $turn)<g transform="rotate({{ $turn }})"><circle cy="-37" r="15" /><circle cy="-37" r="12.500" /><path d="M9-13 17-25" /></g>@endforeach
</svg>
