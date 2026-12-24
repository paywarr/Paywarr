@props(['name', 'src' => null, 'key' => 0])
{{-- A subscription's sign: its picture if the shop gave it one, else its first letter on its own metal. The same product has the same metal everywhere. --}}
<span {{ $attributes->class(['em-mark', 'is-drawn' => !$src]) }} data-em-metal="{{ abs((int) $key) % 4 }}" aria-hidden="true">@if($src)<img src="{{ $src }}" alt="" decoding="async">@else{{ mb_strtoupper(mb_substr(trim($name), 0, 1)) }}@endif</span>
