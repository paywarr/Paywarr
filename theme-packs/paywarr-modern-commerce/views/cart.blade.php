@php(require base_path('themes/paywarr/data/texts.php'))
<div class="mc-page mc-till">
    <div class="mc-till-form">
        <nav class="mc-crumbs" aria-label="{{ __('Order steps') }}"><a href="{{ route('home') }}" wire:navigate>{{ __('Choose') }}</a> <span>{{ __('Configure') }}</span> <span aria-current="step">{{ __('Cart') }}</span></nav>
        <h1>{{ __('Your cart') }}</h1>
        @if(Cart::items()->count() === 0)<p class="mc-empty">{{ __('product.empty_cart') }} <a class="mc-link" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::home.subscriptions') }}</a></p>@endif
        <ul class="mc-lines">
            @foreach(Cart::items() as $item)
            <li><div><h2>{{ $item->product->name }}</h2><p>@include('parts.cart.options')</p></div><strong>{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <small>({{ $item->price }} each)</small>@endif</strong><div>@include('parts.cart.actions')</div></li>
            @endforeach
        </ul>
    </div>
    @if(Cart::items()->count() > 0)
    <div class="mc-receipt">
        <h2>{{ __('product.order_summary') }}</h2>
        @include('parts.cart.totals')
        @include('parts.cart.coupon')
        @include('parts.cart.submit')<i class="mc-barcode" aria-hidden="true"></i>
    </div>
    @endif
</div>
