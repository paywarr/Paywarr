@php(require base_path('themes/paywarr/data/texts.php'))
@php($picture = fn ($product) => $product->image ? Storage::url($product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product'))
<div class="cr-wrap cr-page">
    @if(Cart::items()->count() > 0)
    <x-stops :at="3" />
    <header class="cr-page-h"><h1>{{ __('Your cart') }}</h1></header>
    <div class="cr-prod">
        <ul class="cr-lines">
            @foreach(Cart::items() as $item)
            <li class="cr-pane">
                <x-thumb :src="$picture($item->product)" />
                <div>
                    <h2 class="cr-h">{{ $item->product->name }}</h2>
                    <div class="cr-soft">@include('parts.cart.options')</div>
                    @include('parts.cart.actions')
                </div>
                <p class="cr-am"><span class="cr-num">{{ $item->price->format($item->price->total * $item->quantity) }}</span>@if($item->quantity > 1)<small>{{ $item->quantity }} × {{ $item->price }}</small>@endif</p>
            </li>
            @endforeach
        </ul>
        <aside class="cr-pane cr-d2 cr-thread cr-buy" aria-labelledby="cr-total">
            <h2 class="cr-h" id="cr-total">{{ __('product.order_summary') }}</h2>
            @include('parts.cart.totals')
            @include('parts.cart.coupon')
            @include('parts.cart.submit')
        </aside>
    </div>
    @else
    <header class="cr-page-h"><h1>{{ __('Your cart') }}</h1></header>
    <x-blank :title="__('product.empty_cart')"><a class="cr-btn cr-go" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></x-blank>
    @endif
</div>
