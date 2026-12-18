@php(require base_path('themes/paywarr/data/texts.php'))
<div class="bn-page">
    <h1>{{ __('Your cart') }}</h1>
    <div class="bn-order">
        @if(Cart::items()->count() === 0)
        <div class="bn-tile bn-none"><x-ri-shopping-basket-2-line aria-hidden="true" /><h2>{{ __('product.empty_cart') }}</h2><a class="bn-button" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::home.subscriptions') }}</a></div>
        @else
        <div class="bn-stack">
            @foreach(Cart::items() as $item)
            <article class="bn-tile bn-item"><h2>{{ $item->product->name }}</h2><b>{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) ({{ $item->price }} each)@endif</b><p>@include('parts.cart.options')</p><div>@include('parts.cart.actions')</div></article>
            @endforeach
            <div class="bn-tile">@include('parts.cart.coupon')</div>
        </div>
        <div class="bn-tile bn-total"><h2>{{ __('product.order_summary') }}</h2>@include('parts.cart.totals')@include('parts.cart.submit')</div>
        @endif
    </div>
</div>
