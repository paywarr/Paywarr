@props(['products', 'group' => 0, 'level' => 3])
{{-- Plans side by side, measured against the one the member has. Plain radio fields: they work without a script, and nothing is saved. --}}
@php($o = 'paywarr-theme::overview.')
@php($has = auth()->check() ? collect((require base_path('themes/paywarr/data/overview.php'))()['renewals'])->keyBy('product') : collect())
@php($mine = collect($products)->filter(fn ($one) => $has->has($one['id']))->values()[0] ?? null)
@php($open = collect($products)->filter(fn ($one) => $one['available'])->values())
@php($chosen = ($open->firstWhere('popular', true) ?? $mine ?? $open[min(1, max(0, $open->count() - 1))] ?? $products[0])['id'])
@php($pictured = collect($products)->contains(fn ($one) => (bool) $one['image']))
{{-- The same rows on every plan, each measured against the largest of them. --}}
@php($rows = collect($products)->flatMap(fn ($one) => collect($one['amounts'])->map(fn ($row, $key) => [$key, $row['count']])->values())->groupBy(0)->map(fn ($counts) => max(1, $counts->max(1))))
@if(count($products) === 1)
<x-offer class="cr-pane" :product="$products[0]" :level="$level" :yours="$has->get($products[0]['id'])" main="cr-btn cr-go" quiet="cr-btn" link="cr-link" />
@else
<div class="cr-plans" role="radiogroup" aria-label="{{ __($o . 'plans_title') }}" style="--cr-cols: repeat(var(--pw-columns, {{ min(count($products), count($products) > 4 ? 3 : 4) }}), minmax(0, 1fr))">
    @foreach($products as $product)
    @php($yours = $has->get($product['id']))
    <article data-pw-product class="cr-plan cr-pane cr-d{{ min(3, $loop->iteration) }}" style="grid-row: span {{ $rows->count() + 5 }}">
        <label class="cr-pl-h"><input type="radio" name="cr-plan-{{ $group }}" value="{{ $product['id'] }}" autocomplete="off" @checked($product['id'] === $chosen)><{{ 'h' . (int) $level }} class="cr-nm">{{ $product['name'] }}</{{ 'h' . (int) $level }}>@if($yours)<span class="cr-yours"><x-ri-check-line aria-hidden="true" />{{ __('Yours') }}</span>@elseif($product['popular'])<span class="cr-yours">{{ __('paywarr-theme::home.popular') }}</span>@endif<span class="cr-mk" aria-hidden="true"></span></label>
        <p class="cr-pr">@if($product['available'])<span class="cr-num">{{ $product['price'] }}</span><span>{{ $product['period'] }}</span>@else<x-state tone="inactive" :text="__('paywarr-theme::home.sold_out')" />@endif @if($product['trial'])<em class="cr-df">{{ __('paywarr-theme::home.trial', ['days' => $product['trial']]) }}</em>@endif</p>
        <div class="cr-tx"><x-thumb :src="$product['image']" class="cr-logo" />@if(!$product['image'] && $pictured)<span class="cr-none" aria-hidden="true">{{ mb_strtoupper(mb_substr($product['name'], 0, 1)) }}</span>@endif@if($product['words'])<p>{{ Str::limit($product['words'], 180) }}</p>@endif</div>
        @foreach($rows as $key => $most)
        @php($amount = $product['amounts'][$key] ?? null)
        @php($more = $mine && !$yours && $amount ? $amount['count'] - ($mine['amounts'][$key]['count'] ?? 0) : 0)
        <div class="cr-cap" style="--cr-j: {{ $loop->index }}"><p>{{ $amount['text'] ?? '' }}@if($more) <em @class(['cr-df', 'cr-no' => $more < 0])>{{ $more > 0 ? '+' . $more : __(':count fewer', ['count' => -$more]) }}<span class="sr-only"> {{ __('than you have') }}</span></em>@endif</p>@if($amount)<x-cells :of="min(20, $most)" :in="max(1, (int) round($amount['count'] / $most * min(20, $most)))" />@endif</div>
        @endforeach
        <ul class="cr-has">@foreach(array_merge(array_filter([$product['facts']['access']['value'] ?? null, $product['facts']['server']['value'] ?? null, isset($product['facts']['discord']) ? 'Discord: ' . $product['facts']['discord']['value'] : null]), $product['points']) as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>
        <div class="cr-row">
            @if($yours)<a class="cr-btn cr-go" href="{{ $yours['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $yours['title'] }}</span></a>@endif
            @if($product['available'])<a @class(['cr-btn', 'cr-go' => !$yours]) href="{{ $product['buy'] }}" wire:navigate>{{ __('product.add_to_cart') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
            @if($product['waitlist'])<a @class(['cr-btn', 'cr-go' => !$yours]) href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>
            @elseif(!$product['available'] || !theme('direct_checkout', false))<a class="cr-link" href="{{ $product['url'] }}" wire:navigate>{{ __('paywarr-theme::home.details') }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
        </div>
    </article>
    @endforeach
</div>
@endif
