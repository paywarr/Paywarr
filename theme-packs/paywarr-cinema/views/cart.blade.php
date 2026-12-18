@php(require base_path('themes/paywarr/data/texts.php'))
<div class="cn-page cn-booking">
    <div class="cn-booking-main">
        <p class="cn-hero-line">{{ __('Step :at of :all', ['at' => 3, 'all' => 3]) }}</p>
        <h1>{{ __('Your cart') }}</h1>
        @forelse(Cart::items() as $item)
        <section class="cn-seat">
            @if($item->product->image)<img src="{{ Storage::url($item->product->image) }}" alt="">@endif
            <div><h2>{{ $item->product->name }}</h2><p>@include('parts.cart.options')</p>@include('parts.cart.actions')</div>
            <p class="cn-price">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <span>{{ $item->price }} each</span>@endif</p>
        </section>
        @empty
        <p class="cn-nothing">{{ __('product.empty_cart') }}</p>
        <a class="cn-button" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::home.subscriptions') }}</a>
        @endforelse
    </div>
    @if(Cart::items()->count() > 0)
    <aside class="cn-stub"><div><h2>{{ __('product.order_summary') }}</h2>@include('parts.cart.coupon')</div><div class="cn-stub-end">@include('parts.cart.totals')@include('parts.cart.submit')</div></aside>
    @endif
</div>
