@props(['nr' => null, 'name' => '', 'poster' => null])
{{-- A still from a film that does not exist: eight genres, drawn to work both wide and cropped to a poster. Where the shop shows its
     selection to visitors, the real poster covers it. Colors: --s sky, --m horizon, --l light, --a accent, --d shadow. Decoration only. --}}
@php($nr = abs($nr ?? crc32($name)) % 8)
<span {{ $attributes->merge(['class' => 'pw-film is-' . $nr]) }} aria-hidden="true"><svg viewBox="0 0 320 180" preserveAspectRatio="xMidYMid slice">
    @switch($nr)
    @case(0)
    {{-- Western --}}
    <circle class="l" cx="160" cy="92" r="50" /><path class="m" d="M111 96h98v4h-98zM113 108h94v5h-94zM119 121h82v6h-82z" />
    <path class="a" d="M0 108h26l7-26h40l6 26h24l8 14h98l9-34h14l3-12h30l5 46h24l6-10h20v68H0z" /><path class="d" opacity=".55" d="M0 138q70-14 150-4t170-8v54H0z" /><path class="d" d="M0 154q90-12 180-3t140-5v34H0z" />
    <path class="d" d="M60 152v-26h-9q-5 0-5-5v-12h5v11h9v-24q4-6 8 0v33h8v-13h5v14q0 5-5 5h-8v17z" />
    <path class="d" d="M138 86q8 4 13 2l3-11q6-4 12 0l3 11q5 2 13-2-6 10-22 10t-22-10zM152 95h16v7l9 5q8 18 9 32l-14-4-2 30h-7l-3-26-3 26h-7l-2-30-14 4q1-14 9-32l9-5z" />
    @break
    @case(1)
    {{-- Space --}}
    <path class="w" d="M30 30h2v2h-2zM72 70h2v2h-2zM112 22h2v2h-2zM134 62h1.500v1.500H134zM196 18h2v2h-2zM286 40h2v2h-2zM264 96h2v2h-2zM46 120h2v2h-2zM98 148h2v2h-2zM300 140h2v2h-2zM210 60h1.500v1.500H210zM20 84h1.500v1.500H20zM240 22h1.500v1.500H240z" />
    <circle class="a" cx="196" cy="176" r="86" /><path class="d" opacity=".4" d="M196 90a86 86 0 0 1 0 172 120 120 0 0 0 0-172z" /><path class="m" opacity=".6" d="M116 146q60-16 154-4l6 10q-80-14-164 4zM110 172q70-12 172-2v9H110z" />
    <path fill="none" class="lo" stroke-width="5" d="M96 178C70 150 130 120 206 108s112 8 92 34" /><path fill="none" class="lo" opacity=".5" stroke-width="2" d="M86 176C62 142 130 110 208 98s124 10 102 42" />
    <path fill="none" class="wo" stroke-width="1" d="M146 72q-34 26-60 4T20 20" /><g transform="rotate(14 154 58)"><rect class="m" x="139" y="50" width="30" height="27" rx="6" /><rect class="w" x="143" y="52" width="22" height="26" rx="8" /><path class="wo" fill="none" stroke-width="8" stroke-linecap="round" d="m145 58-13 7-5-8M163 58l12 8 7-5M149 78l-4 15M159 78l5 14" /><circle class="w" cx="154" cy="40" r="13" /><rect class="d" x="145" y="33" width="18" height="13" rx="6" /><path class="l" d="M148 36h7l-4 7h-3z" /><path class="a" d="M148 62h12v7h-12z" /></g>
    @break
    @case(2)
    {{-- Horror --}}
    <circle class="l" cx="182" cy="50" r="30" /><path class="m" opacity=".5" d="M0 96q80-20 160-6t160-10v100H0z" />
    <path class="a" d="m0 130 14-50 14 50 12-64 16 64 14-44 14 44 12-30 10 30h112l10-34 12 34 14-58 16 58 12-40 14 40 8-24 8 24v50H0z" />
    <path class="d" d="m-10 180 24-96 24 96zM34 180l20-74 20 74zM74 180l14-48 14 48zM222 180l16-56 16 56zM248 180l22-88 22 88zM286 180l22-102 22 102z" /><path class="d" d="M0 160q160-14 320 0v20H0z" />
    <path class="d" d="M122 160v-38l-6 2 44-36 18 14v-9h8v16l18 15-6-2v38z" /><path class="l" d="M134 126h12v13h-12zM172 126h12v13h-12z" /><path class="l" d="M151 128h16v32h-16z" /><path class="l" opacity=".4" d="M151 160h16l20 20h-56z" /><path class="d" d="M159 133a4 4 0 1 1 .1 0zM155 135h8l2 14-2 1-1 14h-6l-1-14-2-1z" /><path class="d" d="M139 126h2v13h-2zM134 132h12v2h-12zM177 126h2v13h-2zM172 132h12v2h-12z" />
    @break
    @case(3)
    {{-- Noir --}}
    <path class="m" d="M0 60h30V30h34v50h22V16h30v164H0zM204 180V24h32v36h20V38h36v30h28v112z" /><path class="l" opacity=".75" d="M38 40h6v8h-6zM52 40h6v8h-6zM38 70h6v8h-6zM94 30h6v8h-6zM94 62h6v8h-6zM10 78h6v8h-6zM214 36h6v8h-6zM226 68h6v8h-6zM214 84h6v8h-6zM264 50h6v8h-6zM278 66h6v8h-6zM300 84h6v8h-6z" />
    <path class="l" opacity=".28" d="M196 42 106 180h150z" /><path class="l" opacity=".3" d="M196 42 136 180h96z" /><path class="d" d="M0 162h320v18H0z" /><ellipse class="l" opacity=".5" cx="176" cy="167" rx="64" ry="6" />
    <path class="d" d="M216 166V44q0-14-12-14h-8v4h7q8 0 8 10v122zM184 34h24l5 10h-34z" /><path class="l" d="M183 44h26l-4 5h-18z" />
    <path class="d" d="M134 79q10 1 14-2l3-12q8-5 17 0l3 12q5 3 14 2-6 8-25 8t-26-8zM151 86h17l-1 11q12 3 14 14l4 28h-9l1 8-5 1 2 20h-11l-2-18-3 18h-11l1-20-6-1 2-8h-10l5-28q2-11 14-14z" /><path class="a" d="m155 98 5 5 5-5 2 4-7 8-7-8z" /><path class="a" d="M176 92h7v2h-7z" /><path class="wo" fill="none" opacity=".6" stroke-width="1.500" d="M184 91q6-6 1-12t3-13" />
    @break
    @case(4)
    {{-- The deep --}}
    <circle class="l" cx="206" cy="34" r="17" /><path class="m" d="M0 56q20-6 40 0t40 0 40 0 40 0 40 0 40 0 40 0 40 0v124H0z" /><path class="a" opacity=".55" d="M0 92q80-12 160 0t160 0v88H0z" />
    <path class="l" opacity=".14" d="m120 58-50 122h44l30-122zM176 58l14 122h46L200 58z" />
    <path class="d" d="M136 46h46q-4 13-12 13h-24q-7 0-10-13zM158 14h2v31h-2z" /><path class="w" d="M162 16q16 10 18 27h-18zM156 22q-10 8-12 21h12z" />
    <path class="d" d="M56 136q34-38 104-38 62 0 92 30 18-2 22-22 8 8 8 18 10-2 18-10 0 26-32 32-34 34-106 34-76 0-106-44z" /><path class="w" opacity=".85" d="M60 142q50 16 110 8-30 24-58 24-34-6-52-32z" /><path class="d" d="M76 150q44 10 84 3v2q-42 8-82-2zM88 158q34 6 62 1v2q-32 5-58 1z" /><circle class="l" cx="108" cy="129" r="4" /><path class="d" d="M160 160q4 22 28 24l-8-30z" />
    @break
    @case(5)
    {{-- The giant --}}
    <path class="l" opacity=".3" d="M30 180-6 0h44zM290 180 284 0h44zM70 180 106 0h30z" />
    <path class="a" d="M92 180v-62q0-18 20-20l20-4v-8h-4V40q0-18 32-18t32 18v46h-4v8l20 4q20 2 20 20v62z" /><path class="d" opacity=".35" d="M160 22q32 0 32 18v46h-4v8l20 4q20 2 20 20v62h-68z" /><path class="d" d="M134 46h52v15h-52zM142 72h36v3h-36zM142 78h36v3h-36zM157 4h6v20h-6z" /><circle class="l" cx="160" cy="5" r="5" /><circle class="l" cx="147" cy="53" r="5.500" /><circle class="l" cx="173" cy="53" r="5.500" /><circle class="l" cx="160" cy="118" r="12" /><circle class="w" cx="160" cy="118" r="6" />
    <path class="d" d="M0 124h22v-16h20v30h14v-20h24v34h16v-18h20v22h12v-12h20v18h14v-26h22v20h12v-16h24v-18h20v28h16v-38h22v24h22v18h20v46H0z" /><path class="l" d="M28 118h4v5h-4zM34 130h4v5h-4zM64 130h4v5h-4zM70 142h4v5h-4zM104 146h4v5h-4zM168 148h4v5h-4zM178 138h4v5h-4zM214 138h4v5h-4zM228 148h4v5h-4zM264 124h4v5h-4zM270 138h4v5h-4zM290 136h4v5h-4zM8 136h4v5H8z" />
    @break
    @case(6)
    {{-- Romance --}}
    <g class="l"><circle opacity=".5" cx="44" cy="70" r="20" /><circle opacity=".3" cx="84" cy="40" r="13" /><circle opacity=".4" cx="252" cy="54" r="24" /><circle opacity=".25" cx="292" cy="98" r="16" /><circle opacity=".3" cx="222" cy="100" r="11" /><circle opacity=".25" cx="104" cy="98" r="15" /></g>
    <path class="wo" fill="none" stroke-width="1" opacity=".5" d="m20 10-8 24M60 4l-8 24M116 8l-8 24M204 6l-8 24M240 14l-8 24M292 10l-8 24M30 100l-8 24M70 110l-8 24M236 120l-8 24M276 130l-8 24M308 70l-8 24" />
    <path class="d" d="M0 158h320v22H0z" /><path class="l" opacity=".3" d="M134 162h52l10 18h-72z" />
    <path class="a" d="M104 78q4-44 56-46 52 2 56 46-9-8-18 0-10-8-19 0-9-8-19 0-9-8-19 0-9-8-18 0-10-8-19 0z" /><path class="d" opacity=".3" d="M160 32q52 2 56 46-9-8-18 0-10-8-19 0-2-30-19-46z" /><path class="d" d="M159 24h2v88h-2z" />
    <path class="d" d="M144 99a9 9 0 1 1 .1 0zM132 103q12-5 22 0l5 8-1 18h-6l2 37h-8l-3-28-4 28h-8l1-37-5-2q0-18 5-24zM176 101a8 8 0 1 1 .1 0zM168 84q8-8 16 1l3 18-6-4zM168 104q8-3 15 0 6 12 5 22l6 16h-9l-1 24h-6l-2-22-3 22h-6l-1-24h-8l7-18-6-6 3-6z" />
    @break
    @default
    {{-- The chase --}}
    <circle class="l" cx="160" cy="78" r="44" /><path class="s" d="M116 80h88v4h-88zM119 91h82v5h-82z" /><path class="a" d="m0 100 34-26 22 16 34-34 34 40 14-10 22 16 26-18 20 14 34-42 34 40 20-14 26 20v10H0z" />
    <path class="d" d="M0 104h320v76H0z" /><path class="a" opacity=".5" d="M150 104h20l130 76H20z" /><path class="d" d="M153 104h14l116 76H37z" /><path class="l" d="M159 106h2l1 8h-4zM158 118h4l1 10h-6z" />
    <path class="l" opacity=".18" d="m112 152-60 28h216l-60-28z" /><path class="d" d="M122 132q8-22 16-22h44q8 0 16 22l10 6q3 12 1 26h-10v8h-18v-8h-42v8h-18v-8h-10q-2-14 1-26z" /><path class="m" d="M130 131q6-15 10-15h40q4 0 10 15z" /><path class="s" d="M112 138h96v22h-96z" /><path class="l" d="M114 142h26v7h-26zM180 142h26v7h-26z" /><path class="w" d="M147 143h26v9h-26z" /><path class="a" d="M112 156h96v4h-96z" />
    @endswitch
</svg>@if($poster)<i style="background-image: url('{{ $poster }}')"></i>@endif</span>
