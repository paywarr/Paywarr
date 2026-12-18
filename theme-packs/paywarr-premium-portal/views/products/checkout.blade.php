<div class="pp-page pp-order">
    <header class="pp-head"><x-order-steps :at="2" /><h1>{{ $product->name }}</h1></header>
    <section class="pp-order-main">
        <div class="pp-prose">{!! $product->description !!}</div>
        <div class="pp-fields">@include('parts.checkout.options')</div>
    </section>
    <aside class="pp-sheet pp-sum">
        <h2>{{ __('product.order_summary') }}</h2>
        @if($product->image)<img src="{{ Storage::url($product->image) }}" alt="">@endif
        @include('parts.checkout.totals')
        @include('parts.checkout.submit')
    </aside>
</div>
