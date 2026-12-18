@php(require base_path('themes/paywarr/data/texts.php'))
<div class="pp-page pp-order">
    <header class="pp-head"><x-order-steps :at="3" /><h1>{{ __('Your cart') }}</h1></header>
    @if(Cart::items()->count() === 0)
    <div class="pp-empty"><p>{{ __('product.empty_cart') }}</p><a class="pp-button is-quiet" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::home.subscriptions') }}</a></div>
    @else
    <section class="pp-order-main pp-lines">
        @foreach(Cart::items() as $item)
        <div class="pp-line">
            <div><h2>{{ $item->product->name }}</h2><p class="pp-muted">@include('parts.cart.options')</p></div>
            <p class="pp-line-price">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <small>({{ $item->price }} each)</small>@endif</p>
            <div class="pp-line-actions">@include('parts.cart.actions')</div>
        </div>
        @endforeach
    </section>
    <aside class="pp-sheet pp-sum">
        <h2>{{ __('product.order_summary') }}</h2>
        @include('parts.cart.coupon')
        @include('parts.cart.totals')
        @include('parts.cart.submit')
    </aside>
    @endif
</div>
