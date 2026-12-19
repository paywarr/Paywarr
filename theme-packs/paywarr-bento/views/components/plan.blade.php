@props(['product'])
<div {{ $attributes->merge(['class' => 'bn-tile bn-plan' . ($product['popular'] ? ' is-blue' : '')]) }}>
    <div class="bn-plan-top">
        <h3><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h3>
        @if($product['popular'])<span class="bn-tag">{{ __('paywarr-theme::home.popular') }}</span>@endif
        @if($product['trial'])<span class="bn-tag">{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</span>@endif
    </div>
    @if($product['image'])<img src="{{ $product['image'] }}" alt="" loading="lazy">@elseif(!theme('small_images', false))<x-art :name="$product['name']" />@endif
    @if($product['features'])<ul class="bn-tags">@foreach($product['features'] as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
    <div class="bn-prose">{!! $product['description'] !!}</div>
    <div class="bn-plan-foot"><p><b>{{ $product['price'] }}</b> {{ $product['period'] }}</p>
        @if($product['available'])<a class="bn-button" href="{{ $product['buy'] }}" wire:navigate>{{ __('paywarr-theme::home.choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@else<span>{{ __('paywarr-theme::home.sold_out') }}</span>@endif
    </div>
</div>
