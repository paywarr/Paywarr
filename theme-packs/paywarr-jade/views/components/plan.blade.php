@props(['product', 'among', 'group', 'level' => 3])
{{-- A subscription as a blade. A plain radio field: it works without a script, and nothing is saved. --}}
@php($open = collect($among)->filter(fn ($one) => $one['available'])->values())
@php($chosen = $product['id'] === ($open->firstWhere('popular', true)['id'] ?? $open[min(1, max(0, $open->count() - 1))]['id'] ?? collect($among)->value('id')))
@php($words = Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', (string) $product['description'])))))
{{-- The same meters on every blade, each measured against the largest of them. --}}
@php($top = collect($among)->flatMap(fn ($one) => array_map(fn ($key, $row) => [$key, $row['count']], array_keys($one['amounts']), $one['amounts']))->groupBy(0)->map(fn ($rows) => max(1, $rows->max(1))))
<article {{ $attributes->class('jd-blade jd-rim') }}>
    <div class="jd-base">
        <label class="jd-pick"><input type="radio" name="jd-plan-{{ $group }}" value="{{ $product['id'] }}" autocomplete="off" @checked($chosen)><{{ 'h' . (int) $level }}>{{ $product['name'] }}</{{ 'h' . (int) $level }}></label>
        @if($product['popular'] || $product['trial'])<p class="jd-chips">@if($product['popular'])<span>{{ __('paywarr-theme::home.popular') }}</span>@endif @if($product['trial'])<span>{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</span>@endif</p>@endif
        <p class="jd-price">@if($product['available'])<b>{{ $product['price'] }}</b> <small>{{ $product['period'] }}</small>@else<x-state tone="inactive" :text="__('paywarr-theme::home.sold_out')" />@endif</p>
        @if($product['amounts'])
        <ul class="jd-meters">@foreach($product['amounts'] as $key => $amount)<li><span>{{ $amount['text'] }}</span><i class="jd-gauge" aria-hidden="true" style="--jd-v: {{ round($amount['count'] / $top[$key], 3) }}"></i></li>@endforeach</ul>
        @endif
        <span class="jd-btn is-alt" aria-hidden="true">{{ __('Choose') }}</span>
    </div>
    <div class="jd-more"><div>
        <x-thumb :src="$product['image']" />
        @if($words)<p class="jd-about">{{ Str::limit($words, 200) }}</p>@endif
        @if($product['features'])<ul class="jd-has">@foreach(array_diff($product['features'], array_column($product['amounts'], 'text')) as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>@endif
        <p class="jd-acts">
            @if($product['available'])<a class="jd-btn" href="{{ $product['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
            @if($product['waitlist'])<a class="jd-btn" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>
            @elseif(!theme('direct_checkout', false) || !$product['available'])<a class="jd-btn is-alt" href="{{ $product['url'] }}" wire:navigate>{{ __('paywarr-theme::home.details') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
        </p>
    </div></div>
</article>
