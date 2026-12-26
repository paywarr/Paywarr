@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
<div class="pd-page">
    <p><a class="pd-link" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate>{{ $category->name ?? '' }}</a></p>
    <div class="pd-two is-product">
        <section>
            <h1>{{ $card['name'] }}</h1>
            <div class="pd-prose is-large">{!! $card['description'] !!}</div>
            @if($card['features'])<h2>{{ __($o . 'included') }}</h2><ul class="pd-has">@foreach($card['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>@endif
        </section>
        <aside class="pd-card pd-buy" aria-label="{{ $card['name'] }}">
            @if($card['image'])<img src="{{ $card['image'] }}" alt="{{ $card['name'] }}">@endif
            <p class="pd-price">{{ $card['price'] }} <small>{{ $card['period'] }}</small></p>
            @if($card['trial'])<p class="pd-soft">{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</p>@endif
            @if($card['available'])
            @if($card['stock'] > 0)<p class="pd-soft">{{ __('product.in_stock') }}</p>@endif
            <a class="pd-btn is-main" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
            @else
            <p class="pd-soft">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
            @endif
            <p class="pd-soft pd-small">{{ __($o . 'secure') }}</p>
        </aside>
    </div>
</div>
