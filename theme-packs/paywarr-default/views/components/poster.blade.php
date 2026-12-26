@props(['src' => null])
{{-- A title's picture, through the shop. One that does not come leaves the surface. --}}
<span {{ $attributes->merge(['class' => 'pd-poster']) }} aria-hidden="true">@if($src)<img src="{{ $src }}" alt="" width="200" height="300" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif<x-ri-film-line /></span>
