<div class="hub hub-page hub-cart">
    <header class="hub-order-heading"><h1>{{ app()->getLocale() === 'da' ? 'Din indkøbskurv' : 'Your cart' }}</h1><nav class="hub-flow" aria-label="{{ app()->getLocale() === 'da' ? 'Købstrin' : 'Order steps' }}"><span><b>1</b>{{ app()->getLocale() === 'da' ? 'Vælg' : 'Choose' }}</span><span><b>2</b>{{ app()->getLocale() === 'da' ? 'Tilpas' : 'Configure' }}</span><span aria-current="step"><b>3</b>{{ app()->getLocale() === 'da' ? 'Kurv' : 'Cart' }}</span></nav></header>
    <div class="hub-order-layout">
        <div class="flex flex-col col-span-3 gap-4">
            @if (Cart::items()->count() === 0)
            <h1 class="text-2xl font-semibold">
                {{ __('product.empty_cart') }}
            </h1>
            @endif
            @foreach (Cart::items() as $item)
            <div class="hub-tile hub-cart-item flex flex-row justify-between w-full">
                <div class="flex flex-col gap-1">
                    <h2 class="hub-product-title"><span class="hub-product-icon" aria-hidden="true">▶</span>
                        {{ $item->product->name }}
                    </h2>
                    <p class="text-sm">
                        @include('parts.cart.options')
                    </p>
                </div>
                <div class="flex flex-col justify-between items-end gap-4">
                    <h3 class="text-xl font-semibold p-1">
                        {{ $item->price->format($item->price->total * $item->quantity) }} @if ($item->quantity > 1)
                        ({{ $item->price }} each)
                        @endif
                    </h3>
                    @include('parts.cart.actions')
                </div>
            </div>
            @endforeach
        </div>
        <div class="flex flex-col gap-4">
            @if (Cart::items()->count() > 0)
            <div class="hub-tile hub-order-summary flex flex-col gap-2 w-full col-span-1">
                <h2 class="text-2xl font-semibold mb-3">
                    {{ __('product.order_summary') }}
                </h2>
                @include('parts.cart.coupon')
                @include('parts.cart.totals')

                @include('parts.cart.submit')
            </div>
            @endif
        </div>
    </div>
</div>
