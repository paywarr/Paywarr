@props(['product', 'level' => 3, 'main', 'quiet', 'link', 'yours' => null])
{{-- The only product of its group: what it is, and beside it what it costs and what it gives. "main", "quiet" and "link" are the design's own classes for its buttons; its card comes as class. --}}
<article data-pw-product {{ $attributes->class('pw-offer') }}>
<div class="pw-offer-in">
    <div class="pw-offer-what">
        <header>
            @if($product['image'])<img class="pw-offer-logo" src="{{ $product['image'] }}" alt="" loading="lazy" decoding="async">@endif
            <{{ 'h' . (int) $level }}>{{ $product['name'] }}</{{ 'h' . (int) $level }}>
            @if($yours)<span class="pw-offer-yours"><x-ri-check-line aria-hidden="true" />{{ __('Yours') }}</span>@endif
        </header>
        @if($product['words'])<p>{{ Str::limit($product['words'], 320) }}</p>@endif
        @if($product['points'])<ul>@foreach($product['points'] as $point)<li><x-ri-check-line aria-hidden="true" />{{ $point }}</li>@endforeach</ul>@endif
        @foreach($product['watch'] as $where)<p class="pw-offer-on"><x-ri-tv-2-line aria-hidden="true" />{{ $where }}</p>@endforeach
    </div>
    <div class="pw-offer-buy">
        <p class="pw-offer-price">@if($product['available'])<b>{{ $product['price'] }}</b> <span>{{ $product['period'] }}</span>@else<span>{{ __('paywarr-theme::home.sold_out') }}</span>@endif</p>
        <x-facts :facts="$product['facts']" />
        <div class="pw-offer-go">
            @if($yours)<a class="{{ $main }}" href="{{ $yours['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $yours['title'] }}</span></a>@endif
            @if($product['available'])<a class="{{ $yours ? $quiet : $main }}" href="{{ $product['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
            @if($product['waitlist'])<a class="{{ $yours ? $quiet : $main }}" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>
            @elseif(!$product['available'] || !theme('direct_checkout', false))<a class="{{ $link }}" href="{{ $product['url'] }}" wire:navigate>{{ __('paywarr-theme::home.details') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
        </div>
    </div>
</div>
</article>
