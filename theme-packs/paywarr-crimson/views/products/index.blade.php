@php($card = require base_path('themes/paywarr/data/product.php'))
@php($plans = collect($products->all())->map(fn ($product) => $card($product, $category))->values()->all())
<div class="cr-wrap cr-page">
    <header class="cr-page-h">
        <div>
            <h1>{{ $category->name }}</h1>
            @if($category->description)<div class="cr-under">{!! $category->description !!}</div>@endif
        </div>
        @if(count($categories) > 1)
        <nav class="cr-seg cr-well" aria-label="{{ __('paywarr-theme::overview.plans_title') }}">@foreach($categories as $other)<a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>@endforeach</nav>
        @endif
    </header>
    @if($plans)
    <x-plans :products="$plans" :level="2" />
    @endif
    @if(count($childCategories))
    <x-groups :groups="collect($childCategories)->map(fn ($child) => ['name' => $child->name, 'text' => theme('show_category_description', true) ? strip_tags((string) $child->description) : '', 'url' => route('category.show', ['category' => $child->slug])])->all()" />
    @elseif(!$plans)
    <x-blank :title="__('Nothing here yet')"><a class="cr-btn" href="{{ route('home') }}" wire:navigate>{{ __('navigation.home') }}</a></x-blank>
    @endif
    @include('parts.shop.compare')
</div>
