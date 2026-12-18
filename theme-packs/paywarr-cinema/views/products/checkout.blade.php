<div class="cn-page cn-booking">
    <div class="cn-booking-main">
        <p class="cn-hero-line">{{ __('Step :at of :all', ['at' => 2, 'all' => 3]) }}</p>
        <h1>{{ $product->name }}</h1>
        @include('parts.checkout.options')
        <div class="cn-prose">{!! $product->description !!}</div>
    </div>
    <aside class="cn-stub"><div>@if($product->image)<img src="{{ Storage::url($product->image) }}" alt="">@endif<h2>{{ $product->name }}</h2></div><div class="cn-stub-end">@include('parts.checkout.totals')@include('parts.checkout.submit')</div></aside>
</div>
