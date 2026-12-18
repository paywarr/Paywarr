@php($card = require base_path('themes/paywarr/data/product.php'))
<div class="mc-page mc-catalog">
    <aside>
        <h1>{{ $category->name }}</h1>
        <div class="mc-prose">{!! $category->description !!}</div>
        @if(count($categories) > 1)<ul>@foreach($categories as $other)<li><a href="{{ route('category.show', ['category' => $other->slug]) }}" wire:navigate @if($other->id === $category->id) aria-current="page" @endif>{{ $other->name }}</a></li>@endforeach</ul>@endif
    </aside>
    <div class="{{ theme('small_images', false) ? 'is-small' : '' }}">
        @if(count($childCategories))<ul class="mc-groups">@foreach($childCategories as $child)<li><a href="{{ route('category.show', ['category' => $child->slug]) }}" wire:navigate><strong>{{ $child->name }}</strong> @if(theme('show_category_description', true)){{ strip_tags($child->description) }}@endif</a></li>@endforeach</ul>@endif
        <ul class="mc-rows">
            @foreach($products as $item)
            @php($product = $card($item, $category))
            <li>
                <div class="mc-row-art">@if($product['image'])<img src="{{ $product['image'] }}" alt="" loading="lazy">@else<span aria-hidden="true">{{ mb_substr($product['name'], 0, 1) }}</span>@endif</div>
                <div><h2><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h2><div class="mc-prose">{!! $product['description'] !!}</div>@if($product['features'])<p>{{ implode(', ', $product['features']) }}</p>@endif</div>
                <div class="mc-row-buy"><p class="mc-offer-price"><strong>{{ $product['price'] }}</strong>{{ $product['period'] }}</p>
                    @if($product['available'])<a class="mc-button" href="{{ $product['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@else<p class="mc-out">{{ __('paywarr-theme::home.sold_out') }}</p>@endif
                </div>
            </li>
            @endforeach
        </ul>
    </div>
</div>
