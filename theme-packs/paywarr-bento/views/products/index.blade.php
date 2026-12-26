@php($card = require base_path('themes/paywarr/data/product.php'))
<div class="bn-page">
    <div class="bn-grid bn-category">
        <header class="bn-tile is-blue"><h1>{{ $category->name }}</h1><div class="bn-prose">{!! $category->description !!}</div></header>
        @foreach(count($categories) > 1 ? $categories : [] as $other)
        <a class="bn-tile bn-chip-tile" href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>
        @endforeach
        @foreach($childCategories as $child)
        <a class="bn-tile bn-group" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><h2>{{ $child->name }}</h2>@if(theme('show_category_description', true))<div class="bn-prose">{!! strip_tags($child->description) !!}</div>@endif<span class="bn-plain">{{ __('common.button.view') }}</span></a>
        @endforeach
    </div>
    <div class="bn-plans {{ theme('small_images', false) ? 'is-small' : '' }}">
        @foreach($products as $item)
        <x-plan :product="$card($item, $category)" />
        @endforeach
    </div>
    @include('parts.shop.compare')
</div>
