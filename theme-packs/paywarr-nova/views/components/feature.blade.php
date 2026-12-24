@props(['product', 'level' => 2])
{{-- The shop's most popular subscription, across the page. --}}
@php($words = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $product['description'])))))
<a {{ $attributes->class('nv-feat') }} href="{{ $product['url'] }}" wire:navigate>
    <x-picture :src="$product['image']" :key="$product['id']" />
    <span class="nv-in">
        <span class="nv-tag">{{ __('paywarr-theme::home.popular') }}</span>
        <{{ 'h' . (int) $level }}>{{ $product['name'] }}</{{ 'h' . (int) $level }}>
        @if($words)<span>{{ Str::limit($words, 180) }}</span>@endif
        <span class="nv-acts"><span class="nv-btn is-main">{{ __('paywarr-theme::home.details') }}</span><span>{{ $product['price'] }} {{ $product['period'] }}</span></span>
    </span>
</a>
