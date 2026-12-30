@php(require base_path('themes/paywarr/data/texts.php'))
<div class="em-page">
    <header class="em-head"><h1 id="em-cart">{{ __('Your cart') }}</h1></header>
    @if(Cart::items()->count() === 0)
    <x-blank :title="__('product.empty_cart')"><a class="em-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __('paywarr-theme::overview.explore') }}</a></x-blank>
    @else
    <x-steps :at="3" />
    <div class="em-cols">
        <ul class="em-col" aria-labelledby="em-cart">
            @foreach(Cart::items() as $item)
            <li class="em-card em-line-item">
                <div class="em-id"><x-mark :name="$item->product->name" :src="$item->product->image ? Storage::url($item->product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" :key="$item->product->id" /><div><h2>{{ $item->product->name }}</h2><p class="em-mut">@include('parts.cart.options')</p></div></div>
                <p class="em-sum">{{ $item->price->format($item->price->total * $item->quantity) }}@if($item->quantity > 1) <small>({{ $item->price }} each)</small>@endif</p>
                @include('parts.cart.actions')
            </li>
            @endforeach
        </ul>
        <aside class="em-card em-total" aria-labelledby="em-total">
            <h2 id="em-total">{{ __('product.order_summary') }}</h2>
            @include('parts.cart.coupon')
            @include('parts.cart.totals')
            @include('parts.cart.submit')
        </aside>
    </div>
    @endif
</div>
