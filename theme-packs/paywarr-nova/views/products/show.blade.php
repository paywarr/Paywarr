@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
@php($o = 'paywarr-theme::overview.')
<div class="nv-page">
    <a class="nv-back" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ $category->name ?? '' }}</a>
    <div class="nv-cols">
        <section class="nv-item">
            <div @class(['nv-light', 'has-photo' => $card['image']])>@if($card['image'])<x-thumb :src="$card['image']" />@else<i data-nv-strands="{{ $card['id'] }}" data-nv-open></i>@endif</div>
            <h1>{{ $card['name'] }}</h1>
            @if($card['trial'])<p class="nv-chips"><span>{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</span></p>@endif
            @if(trim(strip_tags($card['description'])) !== '')<div class="nv-prose">{!! $card['description'] !!}</div>@endif
        </section>
        <aside class="nv-order" aria-label="{{ __('product.order_summary') }}">
            @if($card['available'])
            <p class="nv-price"><b>{{ $card['price'] }}</b> <small>{{ $card['period'] }}</small></p>
            @if($card['stock'] > 0)<p class="nv-st" data-tone="success">{{ __('product.in_stock') }}</p>@endif
            <a class="nv-btn is-wide" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>
            <p class="nv-mut">{{ __($o . 'secure') }}</p>
            @else
            <p class="nv-st" data-tone="warning">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
            @endif
        </aside>
    </div>
    @if($card['features'])<section class="nv-band"><h2>{{ __($o . 'included') }}</h2><ul class="nv-has is-large">@foreach($card['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul></section>@endif
    <section class="nv-band"><h2>{{ __($o . 'steps_title') }}</h2><x-steps /></section>
</div>
