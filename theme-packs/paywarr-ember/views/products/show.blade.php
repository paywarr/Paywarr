@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
<div class="em-page">
    <a class="em-back" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $category->name ?? '' }}</a>
    <div class="em-cols">
        <div class="em-col">
            <section class="em-card em-item">
                <div class="em-id"><x-mark class="is-big" :name="$card['name']" :src="$card['image']" :key="$card['id']" /><div><h1>{{ $card['name'] }}</h1>@if($card['trial'])<p class="em-st">{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</p>@endif</div></div>
                @if(trim(strip_tags($card['description'])) !== '')<div class="em-prose">{!! $card['description'] !!}</div>@endif
                @if($card['features'])<h2>{{ __($o . 'included') }}</h2><ul class="em-seats">@foreach($card['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>@endif
            </section>
            <section class="em-sec"><h2>{{ __($o . 'steps_title') }}</h2><ol class="em-card em-way">@foreach(__($o . 'steps') as $step)<li>{{ $step }}</li>@endforeach</ol></section>
        </div>
        <aside class="em-card em-total">
            <h2>{{ __('product.order_summary') }}</h2>
            @if($card['available'])
            <p class="em-price"><b>{{ $card['price'] }}</b> <small>{{ $card['period'] }}</small></p>
            @if($card['stock'] > 0)<p class="em-st" data-tone="success">{{ __('product.in_stock') }}</p>@endif
            <a class="em-btn is-wide" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
            <small>{{ __($o . 'secure') }}</small>
            @else
            <p class="em-st" data-tone="warning">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
            @endif
        </aside>
    </div>
</div>
