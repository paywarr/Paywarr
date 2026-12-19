@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
<div class="pp-page pp-product">
    <div class="pp-product-text">
        <a class="pp-text-link" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate>{{ $category->name ?? '' }}</a>
        <h1>{{ $card['name'] }}</h1>
        <div class="pp-prose is-large">{!! $card['description'] !!}</div>
        @if($card['features'])<ul class="pp-ticks">@foreach($card['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
    </div>
    <aside class="pp-sheet pp-terms">
        @if($card['image'])<img src="{{ $card['image'] }}" alt="{{ $card['name'] }}">@else<span class="pp-plate"><x-film :nr="$card['id']" /></span>@endif
        <p class="pp-terms-price"><strong>{{ $card['price'] }}</strong> {{ $card['period'] }}</p>
        @if($card['trial'])<p class="pp-chip" data-tone="success">{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</p>@endif
        @if($card['available'])
        @if($card['stock'] > 0)<p class="pp-muted">{{ __('product.in_stock') }}</p>@endif
        <a class="pp-button" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
        @else
        <p class="pp-muted">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
        @endif
    </aside>
</div>
