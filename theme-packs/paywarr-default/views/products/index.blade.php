@php($card = require base_path('themes/paywarr/data/product.php'))
<div class="pd-page">
    <header class="pd-head"><div><h1>{{ $category->name }}</h1>@if($category->description)<div class="pd-prose">{!! $category->description !!}</div>@endif</div></header>
    @if(count($categories) > 1)
    <nav class="pw-subtabs" aria-label="{{ __('paywarr-theme::overview.places.shop') }}">@foreach($categories as $other)<a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>@endforeach</nav>
    @endif
    @if(count($childCategories))
    <ul class="pd-card pd-rows pd-part">@foreach($childCategories as $child)<li><a class="pd-row-link" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><span class="pd-grow"><b>{{ $child->name }}</b>@if(theme('show_category_description', true))<small>{{ strip_tags($child->description) }}</small>@endif</span><x-ri-arrow-right-s-line aria-hidden="true" /></a></li>@endforeach</ul>
    @endif
    @if(count($products) === 1)<x-offer class="pd-card" :product="$card($products[0], $category)" :level="2" main="pd-btn is-main" quiet="pd-btn" link="pd-link" />@else<div class="pd-plans">@foreach($products as $item)<x-plan data-pw-product heading="h2" :product="$card($item, $category)" />@endforeach</div>@endif
    @include('parts.shop.compare')
</div>
