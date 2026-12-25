@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
@php($other = array_diff($card['features'], array_column($card['amounts'], 'text')))
<div class="cr-wrap cr-page">
    <x-back :href="route('category.show', ['category' => $category->slug ?? $category])">{{ $category->name ?? '' }}</x-back>
    <div class="cr-prod">
        <article class="cr-pane cr-d2 cr-thread">
            <h1 @class(['cr-p-n', 'cr-long' => mb_strlen($card['name']) > 22])>{{ $card['name'] }}</h1>
            @if(trim(strip_tags($card['description'])) !== '')<div class="cr-lead">{!! $card['description'] !!}</div>@endif
            <x-thumb :src="$card['image']" class="cr-large" />
            @if($card['features'])
            <h2 class="cr-h">{{ __($o . 'included') }}</h2>
            <div class="cr-u-bay cr-well"><div class="cr-bays">
                @if(isset($card['amounts']['streams']))<div class="cr-scr"><ul aria-hidden="true">@for($i = 0; $i < min(8, $card['amounts']['streams']['count']); $i++)<li></li>@endfor</ul><span>{{ $card['amounts']['streams']['text'] }}</span></div>@endif
                @foreach(array_diff_key($card['amounts'], ['streams' => 1]) as $amount)<p>{{ $amount['text'] }}</p>@endforeach
                @if($other)<ul class="cr-bay">@foreach($other as $feature)<li style="--cr-i: {{ $loop->index }}"><span>{{ $feature }}</span></li>@endforeach</ul>@endif
            </div></div>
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
