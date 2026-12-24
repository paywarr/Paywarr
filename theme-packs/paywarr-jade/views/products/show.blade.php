@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
<div class="jd-page">
    <a class="jd-back" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $category->name ?? '' }}</a>
    <div class="jd-term jd-well">
        <section class="jd-plate jd-item">
            <x-thumb :src="$card['image']" />
            <h1>{{ $card['name'] }}</h1>
            @if($card['trial'])<p class="jd-chips"><span>{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</span></p>@endif
            @if(trim(strip_tags($card['description'])) !== '')<div class="jd-prose">{!! $card['description'] !!}</div>@endif
            @if($card['features'])<h2>{{ __($o . 'included') }}</h2><ul class="jd-has">@foreach($card['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>@endif
        </section>
        <aside class="jd-slip" aria-label="{{ __('product.order_summary') }}">
            @if($card['available'])
            <p class="jd-price"><b>{{ $card['price'] }}</b> <small>{{ $card['period'] }}</small></p>
            @if($card['stock'] > 0)<p>{{ __('product.in_stock') }}</p>@endif
            <a class="jd-btn is-ink is-wide" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
            <p>{{ __($o . 'secure') }}</p>
            @else
            <p>{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
            @endif
        </aside>
    </div>
    <x-lockup />
</div>
