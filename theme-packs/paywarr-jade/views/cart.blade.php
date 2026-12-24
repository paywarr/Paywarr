@php(require base_path('themes/paywarr/data/texts.php'))
<div class="jd-page">
    @if(Cart::items()->count() === 0)
    <header class="jd-head"><h1>{{ __('Your cart') }}</h1></header>
    <x-blank :title="__('product.empty_cart')"><a class="jd-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></x-blank>
    @else
    <x-order-steps :at="3" />
    <div class="jd-term jd-well">
        <section class="jd-plate" aria-labelledby="jd-cart">
            <h1 id="jd-cart">{{ __('Your cart') }}</h1>
            @foreach(Cart::items() as $item)
            <div class="jd-cart-item">
                <x-thumb :src="$item->product->image ? Storage::url($item->product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" />
                <div><h2>{{ $item->product->name }}</h2><p class="jd-mut">@include('parts.cart.options')</p>@include('parts.cart.actions')</div>
                <p class="jd-sum">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <small>({{ $item->price }} each)</small>@endif</p>
            </div>
            @endforeach
        </section>
        <aside class="jd-slip jd-totals" aria-labelledby="jd-total"><h2 id="jd-total">{{ __('product.order_summary') }}</h2>@include('parts.cart.totals')@include('parts.cart.coupon')@include('parts.cart.submit')</aside>
    </div>
    @endif
</div>
