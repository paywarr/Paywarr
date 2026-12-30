@props(['light' => 0, 'says' => null])
{{-- A moon lit $light per cent, from the right. --}}
<span {{ $attributes->class('mr-moon') }} style="--x: {{ $light > 0 ? '-' . min(100, max(6, (int) $light)) : 0 }}%" @if($says) title="{{ $says }}" role="img" aria-label="{{ $says }}" @else aria-hidden="true" @endif></span>
