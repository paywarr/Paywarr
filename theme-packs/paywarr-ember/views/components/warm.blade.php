@props(['src' => null, 'percent' => null])
{{-- A poster from the shop's own media server, warm from below as far as it is seen. One that can't be shown leaves plain metal. --}}
<span @class(['em-poster', 'is-warm' => $percent !== null]) @if($percent !== null) style="--em-p: {{ (int) $percent }}%" @endif aria-hidden="true">@if($src)<img src="{{ $src }}" alt="" width="300" height="450" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
