{{-- The engine-turned rosette that banknotes and certificates carry. Decoration only. --}}
<svg {{ $attributes->merge(['class' => 'pp-engraving']) }} viewBox="-100 -100 200 200" fill="none" stroke="currentColor" aria-hidden="true">
    @foreach(range(0, 175, 5) as $turn)<ellipse rx="98" ry="36" transform="rotate({{ $turn }})" />@endforeach
    @foreach(range(0, 170, 10) as $turn)<ellipse rx="46" ry="15" transform="rotate({{ $turn }})" />@endforeach
    <circle r="99" /><circle r="17" />
</svg>
