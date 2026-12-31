@props(['product', 'level' => 3])
{{-- One product in the shop, as a card that leads to its page. --}}
@php($words = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $product['description'])))))
<a {{ $attributes->class(['em-card', 'em-plan', 'is-popular' => $product['popular']]) }} href="{{ theme('direct_checkout', false) && $product['available'] ? $product['buy'] : $product['url'] }}" wire:navigate>
    <span class="em-id"><x-mark :name="$product['name']" :src="$product['image']" :key="$product['id']" /><{{ 'h' . (int) $level }}>{{ $product['name'] }}</{{ 'h' . (int) $level }}></span>
    <span class="em-cost"><span class="em-price">@if($product['available'])<b>{{ $product['price'] }}</b> <small>{{ $product['period'] }}</small>@else<span class="em-st" data-tone="inactive">{{ __('paywarr-theme::home.sold_out') }}</span>@endif</span>
    @if($product['popular'] || $product['trial'])<span class="em-chips">@if($product['popular'])<span class="em-st" data-tone="info">{{ __('paywarr-theme::home.popular') }}</span>@endif @if($product['trial'])<span class="em-st">{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</span>@endif</span>@endif</span>
    @if($words)<span class="em-say">{{ Str::limit($words, 120) }}</span>@endif
    @if($product['features'])<span class="em-has">@foreach($product['features'] as $feature)<span><x-ri-check-line aria-hidden="true" />{{ $feature }}</span>@endforeach</span>@endif
    <span class="em-more" @if(!$product['waitlist']) aria-hidden="true" @endif>{{ $product['waitlist'] ?? __('paywarr-theme::home.details') }}<x-ri-arrow-right-line /></span>
</a>
