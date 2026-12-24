<div class="nv-page">
    <x-order-steps :at="2" />
    <header class="nv-head"><h1>{{ $product->name }}</h1></header>
    <div class="nv-cols">
        <div class="nv-stack">
            <section class="nv-pane nv-fields">@include('parts.checkout.options')</section>
            @if($product->description)<section class="nv-prose">{!! $product->description !!}</section>@endif
        </div>
        <aside class="nv-order nv-totals" aria-labelledby="nv-total">
            <x-thumb :src="$product->image ? Storage::url($product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" />
            <h2 id="nv-total">{{ __('product.order_summary') }}</h2>
            @include('parts.checkout.totals')
            @include('parts.checkout.submit')
        </aside>
    </div>
</div>
