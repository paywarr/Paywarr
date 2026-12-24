@props(['name', 'text' => '', 'url'])
<a class="nv-door" href="{{ $url }}" wire:navigate><span><b>{{ $name }}</b>@if($text)<small>{{ $text }}</small>@endif</span><x-ri-arrow-right-line aria-hidden="true" /></a>
