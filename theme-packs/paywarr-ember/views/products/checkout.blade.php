<div class="em-page">
    <header class="em-head"><h1>{{ $product->name }}</h1></header>
    <x-steps :at="2" />
    <div class="em-cols">
        <div class="em-col">
            <section class="em-card em-fields">@include('parts.checkout.options')</section>
            @if($product->description)<section class="em-card em-prose">{!! $product->description !!}</section>@endif
        </div>
        <aside class="em-card em-total" aria-labelledby="em-total">
            <div class="em-id"><x-mark :name="$product->name" :src="$product->image ? Storage::url($product->image) : (require base_path('themes/paywarr/data/picture.php'))('art_product')" :key="$product->id" /><h2 id="em-total">{{ __('product.order_summary') }}</h2></div>
            @include('parts.checkout.totals')
            @include('parts.checkout.submit')
        </aside>
    </div>
</div>
