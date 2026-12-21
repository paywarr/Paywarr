@props(['nr' => 0])
{{-- Stream's own picture for a title without one: a coast at night, the sky, ridges and water shifted by its number. --}}
@php($n = abs((int) $nr))
@php($hue = [205, 265, 190, 230, 285, 175, 245, 215][$n % 8])
@php($ridge = [[0, 62, 18, 40, 34, 58, 52, 30, 70, 48, 86, 36, 100, 54], [0, 50, 14, 58, 30, 34, 46, 52, 62, 28, 80, 46, 100, 40], [0, 66, 22, 44, 38, 60, 56, 38, 72, 56, 90, 42, 100, 60]][$n % 3])
<svg {{ $attributes->merge(['class' => 'sx-still']) }} viewBox="0 0 100 100" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="sx-sky-{{ $n }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="hsl({{ $hue }} 45% 14%)" /><stop offset=".55" stop-color="hsl({{ $hue + 20 }} 40% 32%)" /><stop offset="1" stop-color="hsl({{ $hue - 30 }} 55% 62%)" /></linearGradient>
        <linearGradient id="sx-sea-{{ $n }}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="hsl({{ $hue }} 35% 26%)" /><stop offset="1" stop-color="hsl({{ $hue }} 40% 6%)" /></linearGradient>
    </defs>
    <rect width="100" height="100" fill="url(#sx-sky-{{ $n }})" />
    <circle cx="{{ 20 + ($n * 23) % 60 }}" cy="{{ 18 + ($n * 7) % 14 }}" r="{{ 4 + $n % 3 }}" fill="hsl({{ $hue - 30 }} 60% 88% / .85)" />
    <path d="M0 74 L{{ implode(' L', array_map(fn ($pair) => implode(' ', $pair), array_chunk(array_map(fn ($v, $i) => $i % 2 ? $v + 12 : $v, $ridge, array_keys($ridge)), 2))) }} L100 74 Z" fill="hsl({{ $hue }} 30% 22%)" />
    <path d="M0 74 L{{ implode(' L', array_map(fn ($pair) => implode(' ', $pair), array_chunk(array_map(fn ($v, $i) => $i % 2 ? min(74, $v + 24) : $v, array_reverse($ridge), array_keys($ridge)), 2))) }} L100 74 Z" fill="hsl({{ $hue }} 35% 12%)" />
    <rect y="74" width="100" height="26" fill="url(#sx-sea-{{ $n }})" />
    <rect x="{{ 14 + ($n * 23) % 60 }}" y="76" width="12" height=".8" fill="hsl({{ $hue - 30 }} 60% 85% / .5)" /><rect x="{{ 17 + ($n * 23) % 60 }}" y="80" width="6" height=".6" fill="hsl({{ $hue - 30 }} 60% 85% / .3)" />
</svg>
