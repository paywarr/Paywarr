@php($card = require base_path('themes/paywarr/data/product.php'))
@php($cards = collect($products->all())->map(fn ($item) => $card($item, $category)))
@php($feature = $cards->count() > 3 ? $cards->firstWhere('popular', true) : null)
<div class="nv-wrap">
    <header class="nv-head">
        <div><h1>{{ $category->name }}</h1>@if($category->description)<div class="nv-prose">{!! $category->description !!}</div>@endif</div>
        @if(count($categories) > 1)
        <nav class="pw-subtabs" aria-label="{{ __('paywarr-theme::overview.plans_title') }}">
            @foreach($categories as $other)<a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>@endforeach
        </nav>
        @endif
    </header>
    @if($feature)<x-feature data-pw-product :product="$feature" />@endif
    @if(count($childCategories))
    <div class="nv-tiles">
        @foreach($childCategories as $child)
        <a class="nv-pane nv-tile" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><span><b>{{ $child->name }}</b>@if(theme('show_category_description', true))<small>{{ strip_tags($child->description) }}</small>@endif</span><x-ri-arrow-right-line class="nv-i" aria-hidden="true" /></a>
        @endforeach
    </div>
    @endif
    <div class="nv-sec nv-grid {{ $cards->count() < 3 ? 'is-two' : '' }}">
        @foreach($cards as $product)
        @continue($product['id'] === ($feature['id'] ?? null))
        <x-product-card data-pw-product :product="$product" :level="2" style="--nv-k: {{ min($loop->index, 8) }}" />
        @endforeach
    </div>
</div>
