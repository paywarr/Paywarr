@props(['href'])
<a class="cr-link cr-back" href="{{ $href }}" wire:navigate><x-ri-arrow-left-s-line aria-hidden="true" />{{ $slot }}</a>
