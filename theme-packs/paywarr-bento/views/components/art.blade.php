@props(['kind' => null, 'name' => ''])
{{-- One small picture on a coloured tile. Without a kind, the same name always gets the same one. --}}
@php($kind ??= ['sun', 'popcorn', 'clap', 'reel', 'moon'][hexdec(hash('adler32', $name)) % 5])
<div {{ $attributes->merge(['class' => 'bn-art is-' . $kind]) }} aria-hidden="true"><svg viewBox="0 0 100 100">
    @switch($kind)
    @case('sun')
    <g class="turn">@foreach(range(0, 330, 30) as $turn)<rect class="y" x="47" y="4" width="6" height="15" rx="3" transform="rotate({{ $turn }} 50 50)" />@endforeach</g>
    <circle class="y" cx="50" cy="50" r="25" /><path class="k line" d="M41 47v3M59 47v3M41 57q9 9 18 0" />
    @break
    @case('bars')
    @foreach([34, 62, 46, 76, 54, 30] as $at => $tall)<rect class="bar {{ $at % 2 ? 'y' : 'w' }}" x="{{ 8 + $at * 15 }}" y="{{ 88 - $tall }}" width="10" height="{{ $tall }}" rx="5" style="--at: {{ $at }}" />@endforeach
    @break
    @case('popcorn')
    @foreach([[34, 34], [50, 26], [66, 34], [42, 42], [59, 43]] as $at => [$x, $y])<g class="pop" style="--at: {{ $at }}"><circle class="w" cx="{{ $x }}" cy="{{ $y }}" r="9" /><circle class="w" cx="{{ $x + 6 }}" cy="{{ $y + 4 }}" r="7" /><circle class="y" cx="{{ $x + 1 }}" cy="{{ $y + 2 }}" r="3" /></g>@endforeach
    <path class="w" d="M25 46h50l-7 46H32z" /><path class="b" d="M25 46h10l4 46h-7zM45 46h10l-1 46h-8zM65 46h10l-7 46h-7z" />
    @break
    @case('moon')
    <path class="y" d="M62 18a34 34 0 1 0 20 46A29 29 0 0 1 62 18z" />
    @foreach([[76, 26, 4], [86, 44, 2.5], [22, 20, 2.5], [68, 44, 2]] as $at => [$x, $y, $size])<circle class="w star" cx="{{ $x }}" cy="{{ $y }}" r="{{ $size }}" style="--at: {{ $at }}" />@endforeach
    @break
    @case('play')
    <circle class="w ring" cx="50" cy="50" r="32" /><circle class="w" cx="50" cy="50" r="32" /><path class="b" d="M42 35.500a3 3 0 0 1 4.500-2.600L67 47.400a3 3 0 0 1 0 5.200L46.500 67A3 3 0 0 1 42 64.500z" />
    @break
    @case('clap')
    <rect class="k" x="14" y="42" width="72" height="44" rx="7" /><path class="w" d="M24 56h34v5H24zM24 68h22v5H24z" />
    <g class="arm"><rect class="k" x="14" y="27" width="72" height="14" rx="4" /><path class="w" d="m24 27h10l-8 14H16zM46 27h10l-8 14H38zM68 27h10l-8 14H60z" /></g>
    @break
    @default
    <g class="turn"><circle class="k" cx="50" cy="50" r="40" />@foreach(range(0, 288, 72) as $turn)<circle class="y" cx="50" cy="26" r="10" transform="rotate({{ $turn }} 50 50)" />@endforeach<circle class="y" cx="50" cy="50" r="5" /></g>
    @endswitch
</svg></div>
