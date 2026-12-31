@php($card = require base_path('themes/paywarr/data/product.php'))
@php($cards = collect($products->all())->map(fn ($item) => $card($item, $category))->all())
<div class="nv-page">
    <header class="nv-head">
        <div><h1>{{ $category->name }}</h1>@if($category->description)<div class="nv-prose">{!! $category->description !!}</div>@endif</div>
        @if(count($categories) > 1)
        <nav class="pw-subtabs" aria-label="{{ __('paywarr-theme::overview.plans_title') }}">
            @foreach($categories as $other)<a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>@endforeach
        </nav>
        @endif
    </header>
    @if(count($childCategories))
    <div class="nv-doors">@foreach($childCategories as $child)<x-door :name="$child->name" :text="theme('show_category_description', true) ? strip_tags($child->description) : ''" :url="route('category.show', ['category' => $child->slug])" />@endforeach</div>
    @endif
    @if(count($cards) === 1)<x-offer class="nv-pane" :product="$cards[0]" :level="2" main="nv-btn" quiet="nv-btn is-quiet" link="nv-link" />@elseif($cards)<x-plans :count="count($cards)">@foreach($cards as $product)<x-plan data-pw-product :$product :among="$cards" group="shop" :level="2" style="--nv-k: {{ $loop->index }}" />@endforeach</x-plans>@endif
    @include('parts.shop.compare')
</div>
