@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- Jade names no trade: neutral words stand in until the shop fills in the theme fields. --}}
@php($titleHtml = theme('hero_title', '') ? $titleHtml : e($sellsWatching ? __('paywarr-theme::home.badge') : __($o . 'hero_title')))
@php($text = theme('home_page_text', '') || $sellsWatching ? $text : e(__($o . 'hero_text')))
@php($button = theme('hero_button', '') || $sellsWatching ? $button : __($o . 'hero_button'))
@php($faq = $types ? $faq : __($o . 'faq'))
@php($front = (require base_path('themes/paywarr/data/picture.php'))('art_front'))
@php($first = collect($shelves)->pluck('products')->flatten(1)->filter(fn ($one) => $one['available'] ?? false)->sortByDesc('popular')->values()[0] ?? null)
<div class="jd-page jd-home">
    <section class="jd-hero">
        <div>
            @if(theme('hero_badge', ''))<p class="jd-chips"><span>{{ theme('hero_badge') }}</span></p>@endif
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            <div class="jd-intro">{!! $text !!}</div>
            <p class="jd-acts">
                @if($shopLocked)
                <a class="jd-btn" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <a class="jd-btn" href="{{ $plansUrl }}">{{ $button }}</a>
                @endif
                @if($user)
                <a class="jd-btn is-alt" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)
                <a class="jd-btn is-alt" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                @endif
            </p>
        </div>
        @if($front)
        <img class="jd-photo" src="{{ $front }}" alt="" decoding="async">
        @else
        <div class="jd-show">
            @if($first)
            <x-dial :big="$first['price']" :say="$first['period']" />
            <p class="jd-tag jd-well"><x-mark tone="success" /><b>{{ $first['name'] }}</b></p>
            @else
            <x-dial :big="config('app.name')" say="" />
            @endif
        </div>
        @endif
    </section>
{!! (require base_path('themes/paywarr/data/region.php'))('home.hero') !!}    {!! hook('pages.home.top') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.main') !!}
    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <div id="subscriptions" data-pw-block="plans">
        @foreach($shelves as $shelf)
        <section class="jd-sect">
            <h2>{{ count($shelves) > 1 || $shelf['description'] ? $shelf['name'] : __($o . 'plans_title') }}</h2>
            @if($shelf['description'])<div class="jd-prose">{!! $shelf['description'] !!}</div>@endif
            @if(count($shelf['products']) === 1)<x-offer class="jd-plate" :product="$shelf['products'][0]" :level="3" main="jd-btn" quiet="jd-btn is-alt" link="jd-link" />@elseif($shelf['products'])<x-plans :count="count($shelf['products'])">@foreach($shelf['products'] as $product)<x-plan data-pw-product :product="$product" :among="$shelf['products']" :group="$loop->parent->index" />@endforeach</x-plans>@endif
            @if($shelf['groups'])<div class="jd-doors">@foreach($shelf['groups'] as $group)<x-door :name="$group['name']" :text="strip_tags($group['description'])" :url="$group['url']" />@endforeach</div>@endif
        </section>
        @endforeach
    </div>
    @endif
    @elseif($block === 'guide')
    <x-lockup data-pw-block="guide" />
    @else
    <section data-pw-block="faq" class="jd-sect jd-ask"><h2>{{ __($h . 'faq_title') }}</h2><div>@foreach($faq as $item)<details @if($loop->first) open @endif><summary>{{ $item['question'] }}<x-ri-add-line aria-hidden="true" /></summary><p>{{ $item['answer'] }}</p></details>@endforeach</div></section>
    @endif
    @endforeach
    {!! hook('pages.home') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.end') !!}
</div>
