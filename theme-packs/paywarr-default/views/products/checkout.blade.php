<div class="pd-page">
    <header class="pd-head"><h1>{{ $product->name }}</h1></header>
    <x-steps :at="2" />
    <div class="pd-two is-order">
        <section class="pd-card pd-native">@if($product->description)<div class="pd-prose">{!! $product->description !!}</div>@endif @include('parts.checkout.options')</section>
        <aside class="pd-card pd-sum" aria-labelledby="pd-sum"><h2 id="pd-sum">{{ __('product.order_summary') }}</h2>@if($product->image)<img src="{{ Storage::url($product->image) }}" alt="">@endif @include('parts.checkout.totals') @include('parts.checkout.submit')</aside>
    </div>
</div>
