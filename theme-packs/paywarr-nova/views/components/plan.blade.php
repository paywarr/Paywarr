@props(['product', 'among', 'group', 'level' => 3])
{{-- A subscription beside the others; the chosen one opens. A plain radio field: it works without a script, and nothing is saved. --}}
@php($open = collect($among)->filter(fn ($one) => $one['available'])->values())
@php($chosen = $product['id'] === ($open->firstWhere('popular', true)['id'] ?? $open[min(1, max(0, $open->count() - 1))]['id'] ?? collect($among)->value('id')))
@php($words = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $product['description'])))))
<article {{ $attributes->class('nv-plan') }}>
    <label><input type="radio" name="nv-plan-{{ $group }}" value="{{ $product['id'] }}" autocomplete="off" @checked($chosen)><{{ 'h' . (int) $level }}>{{ $product['name'] }}</{{ 'h' . (int) $level }}></label>
    @if($words)<p class="nv-about">{{ Str::limit($words, 160) }}</p>@endif
    @if($product['popular'] || $product['trial'])<p class="nv-chips">@if($product['popular'])<span>{{ __('paywarr-theme::home.popular') }}</span>@endif @if($product['trial'])<span>{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</span>@endif</p>@endif
    <div @class(['nv-light', 'has-photo' => $product['image']])>@if($product['image'])<x-thumb :src="$product['image']" />@else<i data-nv-strands="{{ $product['id'] }}" data-nv-open></i>@endif</div>
    <p class="nv-price">@if($product['available'])<b>{{ $product['price'] }}</b> <small>{{ $product['period'] }}</small>@else<span class="nv-st" data-tone="inactive">{{ __('paywarr-theme::home.sold_out') }}</span>@endif</p>
    <div class="nv-more"><div>
        @if($product['features'])<ul class="nv-has">@foreach($product['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>@endif
        <p class="nv-acts">
            @if($product['available'])<a class="nv-btn" href="{{ $product['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
            @if($product['waitlist'])<a class="nv-btn" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>
            @elseif(!theme('direct_checkout', false) || !$product['available'])<a class="nv-btn is-quiet" href="{{ $product['url'] }}" wire:navigate>{{ __('paywarr-theme::home.details') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
        </p>
    </div></div>
</article>
