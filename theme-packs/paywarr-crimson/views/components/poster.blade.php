@props(['src' => null])
{{-- A poster from the shop's own media server. One that can't be shown leaves its plain slab. --}}
<span class="cr-poster" aria-hidden="true">@if($src)<img src="{{ $src }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span>
