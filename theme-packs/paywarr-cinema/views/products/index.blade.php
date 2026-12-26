@php($card = require base_path('themes/paywarr/data/product.php'))
<div class="cn-listing">
    <section class="cn-hero is-short">
        <x-scene :image="$category->image ? Storage::url($category->image) : null" :screen="7" />
        <div class="cn-hero-text"><h1>{{ $category->name }}</h1><div class="cn-prose">{!! $category->description !!}</div></div>
    </section>
    <div class="cn-wide">
        @if(count($categories) > 1)
        <nav class="cn-pills" aria-label="{{ __('paywarr-theme::home.subscriptions') }}">@foreach($categories as $other)<a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>@endforeach</nav>
        @endif
        <div class="cn-grid {{ theme('small_images', false) ? 'is-small' : '' }} {{ theme('direct_checkout', false) ? 'is-direct' : '' }}">
            @foreach($childCategories as $child)
            <a class="cn-poster is-group" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><h3>{{ $child->name }}</h3>@if(theme('show_category_description', true))<div class="cn-prose">{!! strip_tags($child->description) !!}</div>@endif<span>{{ __('common.button.view') }}</span></a>
            @endforeach
            @foreach($products as $item)<x-poster :product="$card($item, $category)" />@endforeach
        </div>
    </div>
    @include('parts.shop.compare')
</div>
