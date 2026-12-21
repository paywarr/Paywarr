@php($card = require base_path('themes/paywarr/data/product.php'))
<div class="sx-browse">
    <header class="sx-browse-head">
        <x-backdrop :image="$category->image ? Storage::url($category->image) : null" :still="$category->id" />
        <p class="sx-eyebrow">{{ __('paywarr-theme::home.subscriptions') }}</p>
        <h1>{{ $category->name }}</h1>
        <div class="sx-prose">{!! $category->description !!}</div>
        @if(count($categories) > 1)
        <nav class="sx-chips" aria-label="{{ __('paywarr-theme::home.subscriptions') }}">@foreach($categories as $other)<a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>@endforeach</nav>
        @endif
    </header>
    <section class="sx-shelf is-grid {{ theme('small_images', false) ? 'is-small' : '' }}">
        @foreach($childCategories as $child)
        <a class="sx-collection" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><b>{{ $child->name }}</b>@if(theme('show_category_description', true))<span>{!! strip_tags($child->description) !!}</span>@endif<em>{{ __('common.button.view') }}</em></a>
        @endforeach
        @foreach($products as $item)<x-title :product="$card($item, $category)" />@endforeach
    </section>
</div>
