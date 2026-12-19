@props(['product'])
<article {{ $attributes->merge(['class' => 'cn-poster' . ($product['popular'] ? ' is-popular' : '')]) }}>
    <div class="cn-poster-art">@if($product['image'])<img src="{{ $product['image'] }}" alt="" loading="lazy">@else<x-poster-art :name="$product['name']" />@endif
        @if($product['popular'])<span class="cn-flag">{{ __('paywarr-theme::home.popular') }}</span>@elseif($product['trial'])<span class="cn-flag">{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</span>@endif
        <h3><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h3>
    </div>
    <div class="cn-poster-text">
        <p class="cn-price">{{ $product['price'] }} <span>{{ $product['period'] }}</span></p>
        @if($product['features'])<p>{{ implode(' · ', $product['features']) }}</p>@endif
        @if($product['description'])<div class="cn-prose">{!! $product['description'] !!}</div>@endif
    </div>
    @if($product['available'])
    <a class="cn-button" href="{{ $product['buy'] }}" wire:navigate>{{ __('paywarr-theme::home.choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
    @else
    <p class="cn-soldout">{{ __('paywarr-theme::home.sold_out') }}</p>
    @endif
</article>
