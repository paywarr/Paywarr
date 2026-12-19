@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
<div class="cn-feature">
    <x-scene :image="$card['image']" :screen="$card['name']" />
    <div class="cn-wide cn-feature-text">
        <p><a class="cn-back" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate>{{ $category->name ?? '' }}</a></p>
        <h1>{{ $card['name'] }}</h1>
        <div class="cn-row cn-feature-buy">
            <p class="cn-price">{{ $card['price'] }} <span>{{ $card['period'] }}</span></p>
            @if($card['available'])
            <a class="cn-button" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
            @if($card['trial'])<span>{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</span>@endif
            @else
            <span class="cn-soldout">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</span>
            @endif
        </div>
        @if($card['features'])<p class="cn-hero-line">{{ implode(' · ', $card['features']) }}</p>@endif
        <div class="cn-prose">{!! $card['description'] !!}</div>
    </div>
</div>
