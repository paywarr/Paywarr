@php($card = require base_path('themes/paywarr/data/product.php'))
<div class="mr-page">
    <header class="mr-head mr-rise">
        <h1>{{ $category->name }}</h1>
        @if($category->description)<div class="mr-prose is-large">{!! $category->description !!}</div>@endif
        @if(count($categories) > 1)
        <nav class="mr-tabs" aria-label="{{ __('paywarr-theme::home.subscriptions') }}">
            @foreach($categories as $other)
            <a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a>
            @endforeach
        </nav>
        @endif
    </header>
    @if(count($childCategories))
    <div class="mr-rows">
        @foreach($childCategories as $child)
        <a class="mr-row" href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><strong>{{ $child->name }}</strong>@if(theme('show_category_description', true))<span class="mr-muted">{{ strip_tags($child->description) }}</span>@endif<span class="mr-arrow" aria-hidden="true">→</span></a>
        @endforeach
    </div>
    @endif
    @if(count($products) === 1)
    <x-offer class="mr-one" :product="$card($products[0], $category)" :level="2" main="mr-button" quiet="mr-button is-ghost" link="mr-text-link" />
    @else
    <div class="mr-compare">
        @foreach($products as $item)
        @php($product = $card($item, $category))
        <article class="mr-option mr-rise {{ $product['popular'] ? 'is-popular' : '' }}" style="--i: {{ $loop->index + 1 }}" x-data x-on:pointermove="const r = $el.getBoundingClientRect(); $el.style.setProperty('--mx', ($event.clientX - r.left) + 'px'); $el.style.setProperty('--my', ($event.clientY - r.top) + 'px'); $el.style.setProperty('--tx', (($event.clientX - r.left) / r.width - .5).toFixed(3)); $el.style.setProperty('--ty', (($event.clientY - r.top) / r.height - .5).toFixed(3))" x-on:pointerleave="$el.style.setProperty('--tx', 0); $el.style.setProperty('--ty', 0)">
            @if($product['image'])<img class="{{ theme('small_images', false) ? 'is-small' : '' }}" src="{{ $product['image'] }}" alt="" loading="lazy">@endif
            <header>
                <h2><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h2>
                @if($product['popular'])<span class="mr-tag">{{ __('paywarr-theme::home.popular') }}</span>@endif
            </header>
            <p class="mr-amount"><strong>{{ $product['price'] }}</strong><span>{{ $product['period'] }}</span></p>
            @if($product['trial'])<p class="mr-note">{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</p>@endif
            <div class="mr-prose">{!! $product['description'] !!}</div>
            @if($product['features'])<ul class="mr-checks">@foreach($product['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
            <div class="mr-option-foot">
                @if($product['available'])
                <a class="mr-button {{ $product['popular'] ? '' : 'is-ghost' }}" href="{{ $product['buy'] }}" wire:navigate>{{ __('paywarr-theme::home.choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
                @else
                <span class="mr-muted">{{ __('paywarr-theme::home.sold_out') }}</span>
                @endif
                @if($product['waitlist'])<a class="mr-button is-ghost" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>
                @elseif(!$product['available'] || !theme('direct_checkout', false))<a class="mr-text-link" href="{{ $product['url'] }}" wire:navigate>{{ __('paywarr-theme::home.details') }}</a>@endif
            </div>
        </article>
        @endforeach
    </div>
    @endif
    @include('parts.shop.compare')
</div>
