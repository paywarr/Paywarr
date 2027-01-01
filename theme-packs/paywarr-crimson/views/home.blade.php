@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- Neutral words until the shop fills in the theme fields; a shop with media servers has its own. --}}
@php($own = fn (string $field, string $filled, string $neutral): string => theme($field, '') || $types ? $filled : $neutral)
@php($products = collect($shelves)->pluck('products')->flatten(1)->filter(fn ($one) => $one['available'])->values())
@php($face = $products->firstWhere('popular', true) ?? $products[min(1, max(0, $products->count() - 1))] ?? null)
@php($under = $products->reject(fn ($one) => $one['id'] === ($face['id'] ?? null))->take(3)->values())
@php($front = (require base_path('themes/paywarr/data/picture.php'))('art_front'))
<div class="cr-home">
    <section class="cr-wrap cr-hero">
        <div class="cr-txt">
            @if(theme('hero_badge', ''))<p class="cr-soft">{{ theme('hero_badge') }}</p>@endif
            <h1 data-pw-headline>{!! $own('hero_title', $titleHtml, e($sellsWatching ? __('paywarr-theme::home.badge') : __($o . 'hero_title'))) !!}</h1>
            <div class="cr-lead">{!! $own('home_page_text', $text, $sellsWatching ? $text : e(__($o . 'hero_text'))) !!}</div>
            <div class="cr-row">
                @if($shopLocked)
                <a class="cr-btn cr-go" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <a class="cr-btn cr-go" href="{{ $plansUrl }}">{{ $own('hero_button', $button, $sellsWatching ? $button : __($o . 'hero_button')) }}</a>
                @endif
                @if($user)
                <a class="cr-btn" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)
                <a class="cr-btn" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                @endif
            </div>
        </div>
        @if($front)
        <img class="cr-photo" src="{{ $front }}" alt="" decoding="async">
        @elseif($face)
        {{-- The shop's own plans as a pile of slabs, the most chosen one on top. --}}
        <div class="cr-pile" style="--cr-m: {{ $under->count() + 1 }}">
            @foreach($under as $one)<a class="cr-lay" style="--cr-k: {{ $loop->iteration }}" href="{{ $one['url'] }}" wire:navigate><span>{{ $one['name'] }}</span><b><span class="cr-num">{{ $one['price'] }}</span> <small>{{ $one['period'] }}</small></b></a>@endforeach
            <div class="cr-face cr-pane cr-d1">
                <div class="cr-hd"><h2>{{ $face['name'] }}</h2><p class="cr-soft"><span class="cr-num">{{ $face['price'] }}</span> {{ $face['period'] }}</p></div>
                @if($face['features'])<ul class="cr-has">@foreach($face['features'] as $feature)<li><x-ri-check-line aria-hidden="true" />{{ $feature }}</li>@endforeach</ul>@endif
                <a class="cr-btn" href="{{ $face['url'] }}" wire:navigate>{{ __($h . 'details') }}<span class="sr-only"> {{ $face['name'] }}</span></a>
            </div>
        </div>
        @endif
    </section>
{!! (require base_path('themes/paywarr/data/region.php'))('home.hero') !!}    <div class="cr-wrap cr-hook">{!! hook('pages.home.top') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('home.main') !!}
    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <div id="subscriptions" data-pw-block="plans">
        @foreach($shelves as $shelf)
        <section @class(['cr-fs', 'cr-band' => $loop->odd])>
            <div class="cr-wrap">
                <h2 class="cr-h2">{{ count($shelves) > 1 || $shelf['description'] ? $shelf['name'] : __($o . 'plans_title') }}</h2>
                @if($shelf['description'])<div class="cr-under">{!! $shelf['description'] !!}</div>@endif
                @if($shelf['products'])<x-plans data-pw-product :products="$shelf['products']" :group="$loop->index" />@endif
                @if($shelf['groups'])<x-groups :groups="array_map(fn ($group) => ['name' => $group['name'], 'text' => strip_tags($group['description']), 'url' => $group['url']], $shelf['groups'])" />@endif
            </div>
        </section>
        @endforeach
    </div>
    @endif
    @elseif($block === 'guide')
    <div class="cr-wrap" data-pw-block="guide">
        <x-next />
        @if($types)
        <section class="cr-fs cr-apps" aria-labelledby="cr-apps"><h2 class="cr-h2" id="cr-apps">{{ __($h . 'apps_title') }}</h2><p class="cr-under">{{ __($h . 'apps_text') }}</p><dl>@foreach($types as $type)<div class="cr-pane"><dt>{{ ucfirst($type) }}</dt><dd>{{ __($h . 'devices')[$type] }}</dd></div>@endforeach</dl></section>
        @endif
        @if($posters)
        {{-- Only where the shop shows its selection to visitors. --}}
        <ul class="cr-row-p cr-show" aria-hidden="true">@foreach($posters as $poster)<li><x-poster :src="is_array($poster) ? $poster['src'] ?? $poster['url'] ?? null : $poster" /></li>@endforeach</ul>
        @endif
    </div>
    @else
    <section class="cr-fs cr-band" data-pw-block="faq">
        <div class="cr-wrap cr-qa"><h2 class="cr-h2">{{ __($h . 'faq_title') }}</h2><div>@foreach($types ? $faq : __($o . 'faq') as $item)<details @if($loop->first) open @endif><summary>{{ $item['question'] }}</summary><p>{{ $item['answer'] }}</p></details>@endforeach</div></div>
    </section>
    @endif
    @endforeach
    <div class="cr-wrap cr-hook">{!! hook('pages.home') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('home.end') !!}
</div>
