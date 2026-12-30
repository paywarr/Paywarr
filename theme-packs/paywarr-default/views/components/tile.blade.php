@props(['src' => null, 'media' => false, 'big' => false])
{{-- What a subscription looks like: its own picture, else a quiet mark. --}}
<span {{ $attributes->merge(['class' => 'pd-tile' . ($big ? ' is-big' : '')]) }} aria-hidden="true">@if($src)<img src="{{ $src }}" alt="" loading="lazy">@elseif($media)<x-ri-film-line />@else<x-ri-stack-line />@endif</span>
