@php($picture = $product->image ? Storage::url($product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product'))
<div class="cr-wrap cr-page">
    <x-stops :at="2" />
    <div class="cr-prod">
        <section class="cr-pane cr-fields" aria-labelledby="cr-product">
            <h1 id="cr-product" @class(['cr-p-n', 'cr-long' => mb_strlen($product->name) > 22])>{{ $product->name }}</h1>
            @include('parts.checkout.options')
            @if($product->description)<div class="cr-prose">{!! $product->description !!}</div>@endif
        </section>
        <aside class="cr-pane cr-d2 cr-thread cr-buy" aria-labelledby="cr-total">
            <x-thumb :src="$picture" class="cr-logo" />
            <h2 class="cr-h" id="cr-total">{{ __('product.order_summary') }}</h2>
            @include('parts.checkout.totals')
            @include('parts.checkout.submit')
        </aside>
    </div>
</div>
