@props(['src' => null])
{{-- Only the shop's own picture; Nova draws nothing in its place. --}}
@if($src)<img {{ $attributes->class('nv-thumb') }} src="{{ $src }}" alt="" loading="lazy" decoding="async">@endif
