<div class="jd-page">
    <x-order-steps :at="2" />
    <div class="jd-term jd-well">
        <div class="jd-plate">
            <h1>{{ $product->name }}</h1>
            <section class="jd-fields">@include('parts.checkout.options')</section>
            @if($product->description)<section class="jd-prose">{!! $product->description !!}</section>@endif
        </div>
        <aside class="jd-slip jd-totals" aria-labelledby="jd-total">
            <x-thumb :src="$product->image ? Storage::url($product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" />
            <h2 id="jd-total">{{ __('product.order_summary') }}</h2>
            @include('parts.checkout.totals')
            @include('parts.checkout.submit')
        </aside>
    </div>
</div>
