@props(['product', 'heading' => 'h3'])
@php($h = 'paywarr-theme::home.')
<article {{ $attributes->merge(['class' => 'pd-plan' . ($product['popular'] ? ' is-popular' : '')]) }}>
    @if($product['image'])<img class="{{ theme('small_images', false) ? 'is-small' : '' }}" src="{{ $product['image'] }}" alt="" loading="lazy">@endif
    <{{ $heading }}><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></{{ $heading }}>
    @if($product['popular'])<span class="pd-tag">{{ __($h . 'popular') }}</span>@endif
    <p class="pd-plan-price"><b class="pd-nr">{{ $product['price'] }}</b> <span>{{ $product['period'] }}</span></p>
    @if($product['trial'])<p class="pd-soft">{{ __($h . 'trial', ['days' => $product['trial']]) }}</p>@endif
    @if($product['description'])<div class="pd-prose">{!! $product['description'] !!}</div>@endif
    @if($product['features'])<ul class="pd-has">@foreach($product['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>@endif
    <div class="pd-plan-foot">
        @if($product['available'])<a class="pd-btn {{ $product['popular'] ? 'is-main' : '' }}" href="{{ $product['buy'] }}" wire:navigate>{{ __($h . 'choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
        @else<span class="pd-soft">{{ __($h . 'sold_out') }}</span>
        @if($product['waitlist'])<a class="pd-btn" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif @endif
    </div>
</article>
