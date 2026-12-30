@php(require base_path('themes/paywarr/data/texts.php'))
<div class="pd-page">
    <header class="pd-head"><h1 id="pd-cart">{{ __('Your cart') }}</h1></header>
    @if(Cart::items()->count() === 0)
    <section class="pd-card pd-empty"><p>{{ __('product.empty_cart') }}</p><a class="pd-btn is-main" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></section>
    @else
    <x-steps :at="3" />
    <div class="pd-two is-order">
        <section class="pd-card" aria-labelledby="pd-cart">
            <ul class="pd-lines">@foreach(Cart::items() as $item)<li><div><h2>{{ $item->product->name }}</h2><div class="pd-soft">@include('parts.cart.options')</div></div><p class="pd-nr">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1)<small>{{ $item->quantity }} × {{ $item->price }}</small>@endif</p><div class="pd-line-acts">@include('parts.cart.actions')</div></li>@endforeach</ul>
        </section>
        <aside class="pd-card pd-sum" aria-labelledby="pd-sum"><h2 id="pd-sum">{{ __('product.order_summary') }}</h2>@include('parts.cart.coupon') @include('parts.cart.totals') @include('parts.cart.submit')</aside>
    </div>
    @endif
</div>
