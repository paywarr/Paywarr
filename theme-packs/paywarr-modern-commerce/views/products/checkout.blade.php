<div class="mc-page mc-till">
    <div class="mc-till-form">
        <nav class="mc-crumbs" aria-label="{{ __('Order steps') }}"><a href="{{ route('products.show', ['category' => $product->category, 'product' => $product->slug]) }}" wire:navigate>{{ __('Choose') }}</a> <span aria-current="step">{{ __('Configure') }}</span> <span>{{ __('Cart') }}</span></nav>
        <h1>{{ __('Configure your subscription') }}</h1>
        @include('parts.checkout.options')
    </div>
    <div class="mc-receipt">
        <h2>{{ __('product.order_summary') }}</h2>
        <div class="mc-receipt-item">@if($product->image)<img src="{{ Storage::url($product->image) }}" alt="">@endif<strong>{{ $product->name }}</strong><div class="mc-prose">{!! $product->description !!}</div></div>
        @include('parts.checkout.totals')
        @include('parts.checkout.submit')
        <i class="mc-barcode" aria-hidden="true"></i>
    </div>
</div>
