@props(['product'])
{{-- A title on a shelf: the picture with its name on a plate, and under it what it costs. --}}
<article {{ $attributes->merge(['class' => 'sx-title' . ($product['popular'] ? ' is-pick' : '')]) }}>
    <div class="sx-title-art">
        @if($product['image'])<img src="{{ $product['image'] }}" alt="" loading="lazy">@else<x-still :nr="$product['id']" />@endif
        @if($product['popular'])<span class="sx-tag">{{ __('paywarr-theme::home.popular') }}</span>@elseif($product['trial'])<span class="sx-tag">{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</span>@endif
        <h3 class="sx-plate"><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h3>
    </div>
    <p class="sx-title-price"><b>{{ $product['price'] }}</b> {{ $product['period'] }}</p>
    @if($product['features'])<p class="sx-small">{{ implode(' · ', array_slice($product['features'], 0, 3)) }}</p>@endif
    @if($product['available'])
    <a class="sx-btn is-line" href="{{ $product['buy'] }}" wire:navigate>{{ __('paywarr-theme::home.choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
    @else
    <p class="sx-small">{{ __('paywarr-theme::home.sold_out') }}</p>
    @endif
</article>
