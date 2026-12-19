@props(['kind'])
{{-- A thing that belongs to a film night, on a coloured tile. --}}
<div {{ $attributes->merge(['class' => 'bn-art is-' . $kind]) }} aria-hidden="true"><svg viewBox="0 0 100 100">
    @switch($kind)
    @case('popcorn')
    @foreach([[34, 34], [50, 26], [66, 34], [42, 42], [59, 43]] as $at => [$x, $y])<g class="pop" style="--at: {{ $at }}"><circle class="w" cx="{{ $x }}" cy="{{ $y }}" r="9" /><circle class="w" cx="{{ $x + 6 }}" cy="{{ $y + 4 }}" r="7" /><circle class="y" cx="{{ $x + 1 }}" cy="{{ $y + 2 }}" r="3" /></g>@endforeach
    <path class="w" d="M25 46h50l-7 46H32z" /><path class="b" d="M25 46h10l4 46h-7zM45 46h10l-1 46h-8zM65 46h10l-7 46h-7z" />
    @break
    @case('remote')
    <g transform="rotate(18 50 50)"><rect class="k" x="31" y="0" width="38" height="100" rx="15" /><circle class="r" cx="41" cy="13" r="4" /><path class="m" d="M54 10h8v6h-8z" /><circle class="m" cx="50" cy="38" r="14" /><circle class="w ok" cx="50" cy="38" r="6" /><path class="m" d="M38 60h10v6H38zM52 60h10v6H52zM38 71h10v6H38zM52 71h10v6H52z" /><path class="y" d="M38 82h24v7H38z" /></g>
    @break
    @case('clap')
    <rect class="k" x="14" y="42" width="72" height="44" rx="7" /><path class="w" d="M24 56h34v5H24zM24 68h22v5H24z" />
    <g class="arm"><rect class="k" x="14" y="27" width="72" height="14" rx="4" /><path class="w" d="m24 27h10l-8 14H16zM46 27h10l-8 14H38zM68 27h10l-8 14H60z" /></g>
    @break
    @default
    <g class="turn"><circle class="k" cx="50" cy="50" r="40" />@foreach(range(0, 288, 72) as $turn)<circle class="y" cx="50" cy="26" r="10" transform="rotate({{ $turn }} 50 50)" />@endforeach<circle class="y" cx="50" cy="50" r="5" /></g>
    @endswitch
</svg></div>
