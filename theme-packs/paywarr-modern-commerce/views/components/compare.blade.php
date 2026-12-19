@props(['products', 'caption'])
{{-- The subscriptions side by side, as a table that can be read row by row. --}}
<div class="mc-compare" style="--mc-n: {{ count($products) }}" role="list" aria-label="{{ $caption }}">
    @foreach($products as $product)
    <section role="listitem" {{ $attributes->merge(['class' => 'mc-offer' . ($product['popular'] ? ' is-popular' : '')]) }}>
        <p class="mc-offer-note">@if($product['popular']){{ __('paywarr-theme::home.popular') }}@elseif($product['trial']){{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}@endif</p>
        <h3><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h3>
        <p class="mc-offer-price"><strong>{{ $product['price'] }}</strong>{{ $product['period'] }}</p>
        @if($product['available'])<a class="mc-button" href="{{ $product['buy'] }}" wire:navigate>{{ __('paywarr-theme::home.choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@else<p class="mc-out">{{ __('paywarr-theme::home.sold_out') }}</p>@endif
        <div class="mc-offer-text">
            @if($product['image'])<img src="{{ $product['image'] }}" alt="" loading="lazy">@else<x-film :nr="$product['id']" />@endif
            @if($product['features'])<ul>@foreach($product['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
            <div class="mc-prose">{!! $product['description'] !!}</div>
        </div>
    </section>
    @endforeach
</div>
