@php(require base_path('themes/paywarr/data/texts.php'))
<div class="nv-wrap">
    @if(Cart::items()->count() === 0)
    <header class="nv-head"><div><h1>{{ __('Your cart') }}</h1></div></header>
    <div class="nv-blank"><x-picture key="lake" /><div><h2>{{ __('product.empty_cart') }}</h2><div class="nv-acts"><a class="nv-btn is-main" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></div></div></div>
    @else
    <x-order-steps :at="3" />
    <header class="nv-head"><div><h1 id="nv-cart">{{ __('Your cart') }}</h1></div></header>
    <div class="nv-det">
        <section class="nv-pane" aria-labelledby="nv-cart">
            @foreach(Cart::items() as $item)
            <div class="nv-item">
                <x-picture :src="$item->product->image ? Storage::url($item->product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" :key="$item->product->id" />
                <div><h2>{{ $item->product->name }}</h2><p class="nv-mut">@include('parts.cart.options')</p>@include('parts.cart.actions')</div>
                <p class="nv-amt">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <small>({{ $item->price }} each)</small>@endif</p>
            </div>
            @endforeach
        </section>
        <aside class="nv-sum" aria-labelledby="nv-total"><div class="nv-bd nv-totals"><h2 id="nv-total">{{ __('product.order_summary') }}</h2>@include('parts.cart.totals')@include('parts.cart.coupon')@include('parts.cart.submit')</div></aside>
    </div>
    @endif
</div>
