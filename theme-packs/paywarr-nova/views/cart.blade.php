@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-page">
    @if(Cart::items()->count() === 0)
    <header class="nv-head"><h1>{{ __('Your cart') }}</h1></header>
    <x-blank :title="__('product.empty_cart')"><a class="nv-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></x-blank>
    @else
    <x-order-steps :at="3" />
    <header class="nv-head"><h1 id="nv-cart">{{ __('Your cart') }}</h1></header>
    <div class="nv-cols">
        <section class="nv-pane" aria-labelledby="nv-cart">
            @foreach(Cart::items() as $item)
            <div class="nv-cart-item">
                <x-thumb :src="$item->product->image ? Storage::url($item->product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" />
                <div><h2>{{ $item->product->name }}</h2><p class="nv-mut">@include('parts.cart.options')</p>@include('parts.cart.actions')</div>
                <p class="nv-sum">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <small>({{ $item->price }} each)</small>@endif</p>
            </div>
            @endforeach
        </section>
        <aside class="nv-order nv-totals" aria-labelledby="nv-total"><h2 id="nv-total">{{ __('product.order_summary') }}</h2>@include('parts.cart.totals')@include('parts.cart.coupon')@include('parts.cart.submit')</aside>
    </div>
    @endif
</div>
