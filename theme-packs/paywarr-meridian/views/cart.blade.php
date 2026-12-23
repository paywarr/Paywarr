@php(require base_path('themes/paywarr/data/texts.php'))
<div class="mr-page mr-order">
    <header class="mr-head"><h1 id="mr-cart">{{ __('Your cart') }}</h1><x-order-steps :at="3" /></header>
    @if(Cart::items()->count() === 0)
    <div class="mr-empty"><p>{{ __('product.empty_cart') }}</p><a class="mr-button is-quiet" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::home.subscriptions') }}</a></div>
    @else
    <section class="mr-order-main mr-lines" aria-labelledby="mr-cart">
        @foreach(Cart::items() as $item)
        <div class="mr-line">
            <div><h2>{{ $item->product->name }}</h2><p class="mr-muted">@include('parts.cart.options')</p></div>
            <p class="mr-line-price">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <small>({{ $item->price }} each)</small>@endif</p>
            <div class="mr-line-actions">@include('parts.cart.actions')</div>
        </div>
        @endforeach
    </section>
    <aside class="mr-sheet mr-sum">
        <h2>{{ __('product.order_summary') }}</h2>
        @include('parts.cart.coupon')
        @include('parts.cart.totals')
        @include('parts.cart.submit')
    </aside>
    @endif
</div>
