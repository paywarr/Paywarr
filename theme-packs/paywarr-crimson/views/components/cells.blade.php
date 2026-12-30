@props(['of', 'in' => 0, 'was' => 0, 'now' => null])
{{-- One cell is one of something real: a day, a screen, an episode. White is yours, red is now. Beside words that say the same. --}}
<span {{ $attributes->class('cr-cells') }} style="--cr-c: {{ max(1, (int) $of) }}" aria-hidden="true">@for($i = 0; $i < $of; $i++)<i @class(['cr-was' => $i < $was, 'cr-now' => $i === $now, 'cr-in' => $i >= $was && $i !== $now && $i < $in]) style="--cr-i: {{ $i }}"></i>@endfor</span>
