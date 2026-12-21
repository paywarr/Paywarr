<div class="sx-sheet">
    <section class="sx-sheet-main">
        <p class="sx-eyebrow">{{ __('Step :at of :all', ['at' => 2, 'all' => 3]) }}</p>
        <h1>{{ $product->name }}</h1>
        @include('parts.checkout.options')
    </section>
    <aside class="sx-receipt">
        @if($product->image)<img class="sx-receipt-art" src="{{ Storage::url($product->image) }}" alt="">@else<x-still class="sx-receipt-art" :nr="$product->id" />@endif
        @include('parts.checkout.totals')
        @include('parts.checkout.submit')
    </aside>
</div>
