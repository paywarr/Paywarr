<div class="nv-wrap">
    <x-order-steps :at="2" />
    <header class="nv-head"><div><h1>{{ $product->name }}</h1></div></header>
    <div class="nv-det">
        <div>
            <section class="nv-pane nv-fields">@include('parts.checkout.options')</section>
            @if($product->description)<section class="nv-prose">{!! $product->description !!}</section>@endif
        </div>
        <aside class="nv-sum" aria-labelledby="nv-total">
            <x-picture :src="$product->image ? Storage::url($product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" :key="$product->id" />
            <div class="nv-bd nv-totals"><h2 id="nv-total">{{ __('product.order_summary') }}</h2>@include('parts.checkout.totals')@include('parts.checkout.submit')</div>
        </aside>
    </div>
</div>
