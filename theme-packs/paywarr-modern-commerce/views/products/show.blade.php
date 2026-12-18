@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
<div class="mc-page mc-item">
    <nav class="mc-crumbs" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('home') }}" wire:navigate>{{ __('navigation.home') }}</a> <a href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate>{{ $category->name ?? '' }}</a> <span>{{ $card['name'] }}</span></nav>
    <div class="mc-item-art">@if($card['image'])<img src="{{ $card['image'] }}" alt="{{ $card['name'] }}">@else<span aria-hidden="true">{{ $card['name'] }}</span>@endif</div>
    <div class="mc-item-buy">
        <h1>{{ $card['name'] }}</h1>
        <p class="mc-offer-price"><strong>{{ $card['price'] }}</strong>{{ $card['period'] }}</p>
        @if($card['available'])
        <a class="mc-button" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
        @if($card['trial'])<p>{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</p>@endif
        @if($card['stock'] > 0)<x-status tone="success">{{ __('product.in_stock') }}</x-status>@endif
        @else
        <x-status tone="inactive">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</x-status>
        @endif
        <div class="mc-prose">{!! $card['description'] !!}</div>
        @if($card['features'])<ul class="mc-list">@foreach($card['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
    </div>
</div>
