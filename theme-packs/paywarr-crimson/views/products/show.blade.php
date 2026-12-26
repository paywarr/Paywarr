@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
<div class="cr-wrap cr-page">
    <x-back :href="route('category.show', ['category' => $category->slug ?? $category])">{{ $category->name ?? '' }}</x-back>
    <div class="cr-prod">
        <article class="cr-pane cr-d2 cr-thread">
            <h1 @class(['cr-p-n', 'cr-long' => mb_strlen($card['name']) > 22])>{{ $card['name'] }}</h1>
            @if(trim(strip_tags($card['description'])) !== '')<div class="cr-lead">{!! $card['description'] !!}</div>@endif
            <x-thumb :src="$card['image']" class="cr-large" />
            @if($card['features'])
            <h2 class="cr-h">{{ __($o . 'included') }}</h2>
            <ul class="cr-has">@foreach($card['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>
            @endif
        </article>
        <aside class="cr-pane cr-buy" aria-label="{{ __('product.order_summary') }}">
            @if($card['available'])
            <p class="cr-total"><span class="cr-num">{{ $card['price'] }}</span><span class="cr-soft">{{ $card['period'] }}</span></p>
            @if($card['trial'])<p><em class="cr-df">{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</em></p>@endif
            @if($card['stock'] > 0)<p class="cr-soft">{{ __('product.in_stock') }}</p>@endif
            <a class="cr-btn cr-go cr-full" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
            <p class="cr-mute">{{ __($o . 'secure') }}</p>
            @else
            <p>{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
            @endif
        </aside>
    </div>
    <x-next />
</div>
