@php($card = require base_path('themes/paywarr/data/product.php'))
<div class="pp-page">
    <header class="pp-head">
        <h1>{{ $category->name }}</h1>
        @if($category->description)<div class="pp-prose">{!! $category->description !!}</div>@endif
        @if(count($categories) > 1)
        <nav class="pp-tabs" aria-label="{{ __('paywarr-theme::home.subscriptions') }}">
            @foreach($categories as $other)
            <a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>
            @endforeach
        </nav>
        @endif
    </header>
    @if(count($childCategories))
    <div class="pp-tiers">
        @foreach($childCategories as $child)
        <a class="pp-tier is-group" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><strong>{{ $child->name }}</strong>@if(theme('show_category_description', true))<span class="pp-prose">{!! strip_tags($child->description) !!}</span>@endif<span class="pp-text-link">{{ __('common.button.view') }}</span></a>
        @endforeach
    </div>
    @endif
    <div class="pp-plans">
        @foreach($products as $item)
        @php($product = $card($item, $category))
        <article class="pp-plan {{ $product['popular'] ? 'is-popular' : '' }}">
            @if($product['image'])<img class="{{ theme('small_images', false) ? 'is-small' : '' }}" src="{{ $product['image'] }}" alt="" loading="lazy">@elseif(!theme('small_images', false))<span class="pp-plate"><x-film :nr="$product['id']" /></span>@endif
            <h2>{{ $product['name'] }}</h2>
            <p class="pp-tier-price"><strong>{{ $product['price'] }}</strong> <span>{{ $product['period'] }}</span></p>
            <div class="pp-prose">{!! $product['description'] !!}</div>
            @if($product['features'])<ul>@foreach($product['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
            <div class="pp-plan-foot">
                @if($product['available'])
                <a class="pp-button" href="{{ $product['buy'] }}" wire:navigate>{{ __('paywarr-theme::home.choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
                @else
                <span class="pp-muted">{{ __('paywarr-theme::home.sold_out') }}</span>
                @endif
                @unless($product['available'] && theme('direct_checkout', false))<a class="pp-text-link" href="{{ $product['url'] }}" wire:navigate>{{ __('paywarr-theme::home.details') }}</a>@endunless
            </div>
        </article>
        @endforeach
    </div>
    @include('parts.shop.compare')
</div>
