@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
@php($words = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $card['description'])))))
@php($short = $words !== '' && mb_strlen($words) <= 170 && !str_contains($card['description'], '<li'))
<div class="nv-product">
    <section class="nv-hero nv-detail">
        <div class="nv-scene"><x-picture :src="$card['image']" :key="$card['id']" :lazy="false" /><i class="nv-beam"></i></div>
        <div class="nv-wrap">
            <a class="nv-back" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $category->name ?? '' }}</a>
            <h1>{{ $card['name'] }}</h1>
            @if($short)<p class="nv-lead">{{ $words }}</p>@endif
            <p class="nv-facts"><span><x-ri-shield-check-line aria-hidden="true" />{{ __($o . 'secure') }}</span>@if($card['trial'])<span><x-ri-calendar-line aria-hidden="true" />{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</span>@endif</p>
        </div>
    </section>
    <div class="nv-wrap nv-det">
        <div>
            @if($words !== '' && !$short)<div class="nv-prose is-large">{!! $card['description'] !!}</div>@endif
            @if($card['features'])
            <section><h2>{{ __($o . 'included') }}</h2><ul class="nv-ticks">@foreach($card['features'] as $feature)<li><x-ri-check-line aria-hidden="true" /><span>{{ $feature }}</span></li>@endforeach</ul></section>
            @endif
            <section class="nv-how"><h2>{{ __($o . 'steps_title') }}</h2><ol>@foreach(__($o . 'steps') as $step)<li><i aria-hidden="true">{{ $loop->iteration }}</i><p>{{ $step }}</p></li>@endforeach</ol></section>
        </div>
        <aside class="nv-sum" aria-label="{{ $card['name'] }}">
            <div class="nv-bd">
                <h2>{{ $card['name'] }}</h2>
                <p class="nv-big"><strong>{{ $card['price'] }}</strong> <span>{{ $card['period'] }}</span></p>
                @if($card['available'])
                @if($card['stock'] > 0)<p class="nv-st" data-tone="success">{{ __('product.in_stock') }}</p>@endif
                <a class="nv-btn is-main is-wide" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
                @else
                <p class="nv-st" data-tone="warning">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
                @endif
            </div>
        </aside>
    </div>
</div>
