@php(require base_path('themes/paywarr/data/texts.php'))
<div class="sx-sheet">
    <section class="sx-sheet-main">
        <p class="sx-eyebrow">{{ __('Step :at of :all', ['at' => 3, 'all' => 3]) }}</p>
        <h1>{{ __('Your cart') }}</h1>
        <ul class="sx-queue">
        @forelse(Cart::items() as $item)
            <li>
                @if($item->product->image)<img src="{{ Storage::url($item->product->image) }}" alt="">@else<x-still :nr="$item->product->id" />@endif
                <div><b>{{ $item->product->name }}</b><div class="sx-small">@include('parts.cart.options')</div>@include('parts.cart.actions')</div>
                <span class="sx-amount">{{ $item->price->format($item->price->total * $item->quantity) }}</span>
            </li>
        @empty
            <li class="sx-empty"><p>{{ __('product.empty_cart') }}</p><a class="sx-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::home.subscriptions') }}</a></li>
        @endforelse
        </ul>
    </section>
    @if(Cart::items()->count() > 0)
    <aside class="sx-receipt"><h2>{{ __('product.order_summary') }}</h2>@include('parts.cart.coupon')@include('parts.cart.totals')@include('parts.cart.submit')</aside>
    @endif
</div>
