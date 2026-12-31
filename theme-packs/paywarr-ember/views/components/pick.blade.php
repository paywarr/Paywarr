@props(['product', 'on' => false])
{{-- One product to choose between: the card, and the order that belongs to it. Only the chosen one's order is shown, without a script. --}}
@php($words = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $product['description'])))))
<div {{ $attributes->class('em-pick') }}>
    <label class="em-card em-plan">
        <input class="em-radio" type="radio" name="em-plan" value="{{ $product['id'] }}" autocomplete="off" @checked($on)>
        <span class="em-id"><x-mark :name="$product['name']" :src="$product['image']" :key="$product['id']" /><b class="em-name">{{ $product['name'] }}</b></span>
        @if($product['popular'] || $product['trial'])<span class="em-chips">@if($product['popular'])<span class="em-st" data-tone="info">{{ __('paywarr-theme::home.popular') }}</span>@endif @if($product['trial'])<span class="em-st">{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</span>@endif</span>@endif
        <span class="em-price">@if($product['available'])<b>{{ $product['price'] }}</b> <small>{{ $product['period'] }}</small>@else<span class="em-st" data-tone="inactive">{{ __('paywarr-theme::home.sold_out') }}</span>@endif</span>
        @if($product['features'])<span class="em-has">@foreach($product['features'] as $feature)<span><x-ri-check-line aria-hidden="true" />{{ $feature }}</span>@endforeach</span>@endif
    </label>
    <section class="em-card em-order" aria-label="{{ $product['name'] }}">
        <h2>{{ $product['name'] }}</h2>
        @if($words)<p class="em-mut">{{ Str::limit($words, 220) }}</p>@endif
        @if($product['available'])
        <p class="em-price"><b>{{ $product['price'] }}</b> <small>{{ $product['period'] }}</small></p>
        <a class="em-btn is-wide" href="{{ $product['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
        @else
        <p class="em-st" data-tone="warning">{{ __('product.out_of_stock', ['product' => $product['name']]) }}</p>
        @if($product['waitlist'])<a class="em-btn is-wide" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
        @endif
        <a class="em-go" href="{{ $product['url'] }}" wire:navigate>{{ __('paywarr-theme::home.details') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
    </section>
</div>
