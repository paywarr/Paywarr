<div class="bn-page bn-order">
    <header class="bn-tile bn-order-name">@if($product->image)<img src="{{ Storage::url($product->image) }}" alt="">@endif<div><h1>{{ $product->name }}</h1><div class="bn-prose">{!! $product->description !!}</div></div></header>
    <section class="bn-tile bn-fields"><h2>{{ __('Configure') }}</h2>@include('parts.checkout.options')</section>
    <section class="bn-tile bn-total"><h2>{{ __('product.order_summary') }}</h2>@include('parts.checkout.totals')@include('parts.checkout.submit')</section>
</div>
