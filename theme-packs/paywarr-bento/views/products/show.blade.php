@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
<div class="bn-page bn-grid bn-one">
    <header class="bn-tile bn-one-name"><a class="bn-plain" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate>{{ $category->name ?? '' }}</a><h1>{{ $card['name'] }}</h1></header>
    <div class="bn-tile bn-one-art">@if($card['image'])<img src="{{ $card['image'] }}" alt="{{ $card['name'] }}">@else<x-blocks />@endif</div>
    <div class="bn-tile is-blue bn-one-price"><p><b>{{ $card['price'] }}</b> {{ $card['period'] }}</p>
        @if($card['trial'])<p>{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</p>@endif
        @if($card['available'])<a class="bn-button is-white" href="{{ $card['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}</a>@else<p>{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>@endif
    </div>
    <div class="bn-tile bn-one-text bn-prose">{!! $card['description'] !!}</div>
    @foreach($card['features'] as $feature)<div class="bn-tile is-sun bn-one-fact">{{ $feature }}</div>@endforeach
</div>
