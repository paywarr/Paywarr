<div class="hub hub-page hub-products-checkout hub-order-layout">
    <header class="hub-order-heading"><h1>{{ app()->getLocale() === 'da' ? 'Tilpas abonnement' : 'Configure subscription' }}</h1><nav class="hub-flow" aria-label="{{ app()->getLocale() === 'da' ? 'Købstrin' : 'Order steps' }}"><span><b>1</b>{{ app()->getLocale() === 'da' ? 'Vælg' : 'Choose' }}</span><span aria-current="step"><b>2</b>{{ app()->getLocale() === 'da' ? 'Tilpas' : 'Configure' }}</span><span><b>3</b>{{ app()->getLocale() === 'da' ? 'Kurv' : 'Cart' }}</span></nav></header>
    <div class="hub-tile hub-checkout-fields flex flex-col gap-4 w-full col-span-3">
        <h2 class="hub-product-title"><span class="hub-product-icon" aria-hidden="true">▶</span>{{ $product->name }}</h2>
        <div class="flex flex-row w-full gap-4">
            @if ($product->image)
                <img src="{{ Storage::url($product->image) }}" alt="{{ $product->name }}" class="max-w-40">
            @endif
            <div class="max-h-28 overflow-y-auto w-full">
                <article class="prose dark:prose-invert prose-sm">
                    {!! $product->description !!}
                </article>
            </div>
        </div>
        @include('parts.checkout.options')
    </div>
    <div class="hub-tile hub-order-summary flex flex-col gap-2 w-full col-span-1 h-fit">
        <h2 class="text-2xl font-semibold  mb-2">
            {{ __('product.order_summary') }}
        </h2>
        @include('parts.checkout.totals')
        @include('parts.checkout.submit')
    </div>
</div>
