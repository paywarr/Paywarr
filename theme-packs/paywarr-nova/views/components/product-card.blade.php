@props(['product', 'level' => 3])
{{-- One product in the shop: the picture is the way in. --}}
@php($h = 'paywarr-theme::home.')
@php($words = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $product['description'])))))
<a {{ $attributes->class(['nv-card', 'is-big', 'is-small' => theme('small_images', false)]) }} href="{{ theme('direct_checkout', false) && $product['available'] ? $product['buy'] : $product['url'] }}" wire:navigate>
    @if($product['popular'])<span class="nv-tag">{{ __($h . 'popular') }}</span>@endif
    <x-picture :src="$product['image']" :key="$product['id']" />
    <span class="nv-tx">
        <span class="nv-row"><{{ 'h' . (int) $level }}>{{ $product['name'] }}</{{ 'h' . (int) $level }}><span class="nv-price">{{ $product['available'] ? $product['price'] . ' ' . $product['period'] : __($h . 'sold_out') }}</span></span>
        @if($words || $product['features'])<span class="nv-say">{{ $words ? Str::limit($words, 120) : implode(', ', $product['features']) }}</span>@endif
        @if($product['trial'])<span class="nv-st">{{ __($h . 'trial', ['days' => $product['trial']]) }}</span>@endif
    </span>
</a>
