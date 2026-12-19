@props(['name' => ''])
{{-- A drawn poster for a subscription without a picture: the same name always gets the same one. --}}
<svg {{ $attributes->merge(['class' => 'cn-art']) }} viewBox="0 0 300 400" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    @switch(hexdec(hash('adler32', $name)) % 3)
    @case(0)
    <path class="b" d="M0 0h300v400H0z" /><circle class="e" cx="150" cy="170" r="96" />
    @foreach([186, 204, 221, 237, 252] as $at => $y)<path class="b" d="M40 {{ $y }}h220v{{ 4 + $at * 2 }}H40z" />@endforeach
    <path class="d" d="M0 262 62 214l44 34 58-52 66 60 70-38v182H0z" /><path class="a" d="M146 262h8l70 138H76z" /><path class="d" d="M149 268h2l2 24h-6zM147 306h6l3 32h-12zM143 354h14l4 46h-22z" />
    @break
    @case(1)
    <path class="a" d="M0 0h300v400H0z" />
    @foreach(range(0, 9) as $ring)<circle class="{{ $ring % 2 ? 'a' : 'd' }}" cx="{{ 150 + $ring * 5 }}" cy="{{ 176 + ($ring % 3) * 5 }}" r="{{ 190 - $ring * 19 }}" />@endforeach
    <path class="p" d="M0 330 300 296v104H0z" /><path class="d" d="M150 218a12 12 0 1 1 .1 0zM136 222h28l5 52-8 3 1 38h-10l-2-34-2 34h-10l1-38-8-3z" /><path class="d" opacity=".35" d="m138 315 24 0 70 85h-64z" />
    @break
    @default
    <path class="c" d="M0 0h300v400H0z" /><path class="e" opacity=".5" d="M70 330 8 0h70zM236 330 190 0h86z" /><path class="e" opacity=".5" d="M120 330 220 0h66z" />
    <circle class="p" cx="214" cy="84" r="30" /><path class="d" d="M0 250h34v-40h30v58h18V176h14v-26h8v26h14v84h24v-44h44v52h16v-92h38v66h20v-30h40v230H0z" />
    @foreach([[44, 226], [44, 244], [92, 196], [104, 214], [92, 232], [158, 232], [172, 250], [216, 196], [230, 214], [216, 232], [272, 232], [284, 250]] as [$x, $y])<path class="e" d="M{{ $x }} {{ $y }}h6v8h-6z" />@endforeach
    @endswitch
</svg>
