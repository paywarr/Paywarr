@php($card = (require base_path('themes/paywarr/data/product.php'))($product, $category))
<article class="sx-detail">
    <x-backdrop :image="$card['image']" :still="$card['id']" />
    <div class="sx-detail-body">
        <a class="sx-eyebrow" href="{{ route('category.show', ['category' => $category->slug ?? $category]) }}" wire:navigate>{{ $category->name ?? '' }}</a>
        <h1>{{ $card['name'] }}</h1>
        <p class="sx-facts"><b>{{ $card['price'] }}</b><span>{{ $card['period'] }}</span>@if($card['trial'])<span class="is-lit">{{ __('paywarr-theme::home.trial', ['days' => $card['trial']]) }}</span>@endif</p>
        <div class="sx-prose">{!! $card['description'] !!}</div>
        @if($card['available'])
        <a class="sx-btn" href="{{ $card['buy'] }}" wire:navigate><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M4 2.5v11l9-5.5z" /></svg>{{ __('product.add_to_cart') }}</a>
        @else
        <p class="sx-small">{{ __('product.out_of_stock', ['product' => $card['name']]) }}</p>
        @endif
    </div>
    @if($card['features'])<ul class="sx-included">@foreach($card['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
</article>
