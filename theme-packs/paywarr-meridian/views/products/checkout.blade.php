<div class="mr-page mr-order">
    <header class="mr-head"><h1>{{ $product->name }}</h1><x-order-steps :at="2" /></header>
    <section class="mr-order-main">
        <div class="mr-prose">{!! $product->description !!}</div>
        <div class="mr-fields">@include('parts.checkout.options')</div>
    </section>
    <aside class="mr-sheet mr-sum">
        <h2>{{ __('product.order_summary') }}</h2>
        @if($product->image)<img src="{{ Storage::url($product->image) }}" alt="">@endif
        @include('parts.checkout.totals')
        @include('parts.checkout.submit')
    </aside>
</div>
