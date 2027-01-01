@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- Ember names no trade: neutral words stand in until the shop fills in the theme fields. --}}
@php($titleHtml = theme('hero_title', '') ? $titleHtml : e($sellsWatching ? __('paywarr-theme::home.badge') : __($o . 'hero_title')))
@php($text = theme('home_page_text', '') || $sellsWatching ? $text : e(__($o . 'hero_text')))
@php($button = theme('hero_button', '') || $sellsWatching ? $button : __($o . 'hero_button'))
@php($faq = $types ? $faq : __($o . 'faq'))
@php($pair = abs((array_search('guide', $blocks, true) ?: 0) - (array_search('faq', $blocks, true) ?: 0)) === 1 && in_array('guide', $blocks, true) && in_array('faq', $blocks, true))
@php($front = (require base_path('themes/paywarr/data/picture.php'))('art_front'))
<div class="em-home">
    <section @class(['em-hero em-page', 'has-art' => $front])>
        @if(theme('hero_badge', ''))<p class="em-st" data-tone="info">{{ theme('hero_badge') }}</p>@endif
        <h1 data-pw-headline>{!! $titleHtml !!}</h1>
        <div class="em-hello">
            <div class="em-lead">{!! $text !!}</div>
            <div class="em-acts">
                @if($shopLocked)
                <a class="em-btn" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <a class="em-btn" href="{{ $plansUrl }}">{{ $button }}</a>
                @endif
                @if($user)
                <a class="em-btn is-quiet" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)
                <a class="em-btn is-quiet" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                @endif
            </div>
        </div>
        @if($front)<img class="em-front" src="{{ $front }}" alt="" decoding="async">@endif
    </section>
    <div class="em-page">
{!! (require base_path('themes/paywarr/data/region.php'))('home.hero') !!}        {!! hook('pages.home.top') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.main') !!}
        @foreach($blocks as $block)
        {{-- Side by side when they follow each other. --}}
        @if($pair && $block !== 'plans' && ($loop->first || $blocks[$loop->index - 1] === 'plans'))<div class="em-pair">@endif
        @if($block === 'plans' && $shelves)
        <div data-pw-block="plans" class="em-shelves" id="subscriptions">
            @foreach($shelves as $shelf)
            <section class="em-shelf" style="--em-n: {{ max(1, min(4, count($shelf['products']))) }}">
                <header><h2>{{ count($shelves) > 1 || $shelf['description'] ? $shelf['name'] : __($o . 'plans_title') }}</h2>
                @if($shelf['description'])<div class="em-prose">{!! $shelf['description'] !!}</div>@endif</header>
                @if(count($shelf['products']) === 1)<x-offer class="em-card" :product="$shelf['products'][0]" :level="3" main="em-btn" quiet="em-btn is-quiet" link="em-go" />@elseif($shelf['products'])<div class="em-plans">@foreach($shelf['products'] as $product)<x-plan data-pw-product :product="$product" style="--em-k: {{ min($loop->index, 8) }}" />@endforeach</div>@endif
                @foreach($shelf['groups'] as $group)
                <a class="em-card em-tile" href="{{ $group['url'] }}" wire:navigate><span><b>{{ $group['name'] }}</b><small>{{ strip_tags($group['description']) }}</small></span><x-ri-arrow-right-line aria-hidden="true" /></a>
                @endforeach
            </section>
            @endforeach
        </div>
        @elseif($block === 'guide')
        <section data-pw-block="guide" class="em-sec"><h2>{{ __($o . 'steps_title') }}</h2><ol class="em-card em-way">@foreach(__($o . 'steps') as $step)<li>{{ $step }}</li>@endforeach</ol></section>
        @elseif($block === 'faq')
        <section data-pw-block="faq" class="em-sec em-ask"><h2>{{ __($h . 'faq_title') }}</h2><div class="em-card">@foreach($faq as $item)<details @if($loop->first) open @endif><summary>{{ $item['question'] }}<x-ri-add-line aria-hidden="true" /></summary><p>{{ $item['answer'] }}</p></details>@endforeach</div></section>
        @endif
        @if($pair && $block !== 'plans' && ($loop->last || $blocks[$loop->index + 1] === 'plans'))</div>@endif
        @endforeach
        {!! hook('pages.home') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.end') !!}
    </div>
</div>
