@props(['src' => null])
{{-- Only the shop's own picture; Crimson draws nothing in its place. --}}
@if($src)<img {{ $attributes->class('cr-thumb') }} src="{{ $src }}" alt="" loading="lazy" decoding="async">@endif
