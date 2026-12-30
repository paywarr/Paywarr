@php($card = require base_path('themes/paywarr/data/product.php'))
@php($cards = collect($products->all())->map(fn ($item) => $card($item, $category)))
@php($can = $cards->filter(fn ($product) => $product['available'])->values())
@php($chosen = $can->firstWhere('popular', true)['id'] ?? $can[0]['id'] ?? $cards[0]['id'] ?? null)
<div class="em-page">
    <header class="em-head">
        <div><h1>{{ $category->name }}</h1>@if($category->description)<div class="em-prose">{!! $category->description !!}</div>@endif</div>
        @if(count($categories) > 1)
        <nav class="pw-subtabs" aria-label="{{ __('paywarr-theme::overview.plans_title') }}">
            @foreach($categories as $other)<a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>@endforeach
        </nav>
        @endif
    </header>
    @foreach($childCategories as $child)
    <a class="em-card em-tile" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><span><b>{{ $child->name }}</b>@if(theme('show_category_description', true))<small>{{ strip_tags($child->description) }}</small>@endif</span><x-ri-arrow-right-line aria-hidden="true" /></a>
    @endforeach
    @if($cards->count() === 1)
    <x-offer class="em-card" :product="$cards[0]" :level="2" main="em-btn" quiet="em-btn is-quiet" link="em-go" />
    @elseif($cards->isNotEmpty())
    <fieldset class="em-picks">
        <legend class="sr-only">{{ __('paywarr-theme::overview.plans_title') }}</legend>
        @foreach($cards as $product)<x-pick data-pw-product :product="$product" :on="$product['id'] === $chosen" />@endforeach
    </fieldset>
    @endif
    @include('parts.shop.compare')
</div>
