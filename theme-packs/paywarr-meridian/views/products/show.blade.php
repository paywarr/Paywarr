@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
<div class="mr-page mr-product">
    <div class="mr-product-text mr-rise">
        <a class="mr-crumb" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate>← {{ $category->name ?? '' }}</a>
        <h1>{{ $card['name'] }}</h1>
        <div class="mr-prose is-large">{!! $card['description'] !!}</div>
        @if($card['features'])
        <section class="mr-included"><h2>{{ __($o . 'included') }}</h2><ul class="mr-checks is-grid">@foreach($card['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul></section>
        @endif
    </div>
    <aside class="mr-buy mr-rise" style="--i: 2" aria-label="{{ $card['name'] }}">
        @if($card['image'])<img src="{{ $card['image'] }}" alt="{{ $card['name'] }}">@endif
        <p class="mr-amount is-large"><strong>{{ $card['price'] }}</strong><span>{{ $card['period'] }}</span></p>
        @if($card['trial'])<p class="mr-note">{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</p>@endif
        @if($card['available'])
        @if($card['stock'] > 0)<p class="mr-muted">{{ __('product.in_stock') }}</p>@endif
        <a class="mr-button is-block" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
        @else
        <p class="mr-muted">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
        @endif
        <p class="mr-assure"><x-ri-shield-check-line class="size-4" aria-hidden="true" />{{ __($o . 'secure') }}</p>
    </aside>
</div>
