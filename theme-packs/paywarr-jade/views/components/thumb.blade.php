@props(['src' => null])
{{-- Only the shop's own picture; Jade draws nothing in its place. --}}
@if($src)<img {{ $attributes->class('jd-thumb') }} src="{{ $src }}" alt="" loading="lazy" decoding="async">@endif
