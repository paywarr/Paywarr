@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- Nova names no trade: neutral words stand in until the shop fills in the theme fields. --}}
@php($titleHtml = theme('hero_title', '') ? $titleHtml : e($sellsWatching ? __('paywarr-theme::home.badge') : __($o . 'hero_title')))
@php($text = theme('home_page_text', '') || $sellsWatching ? $text : e(__($o . 'hero_text')))
@php($button = theme('hero_button', '') || $sellsWatching ? $button : __($o . 'hero_button'))
@php($faq = $types ? $faq : __($o . 'faq'))
@php($front = (require base_path('themes/paywarr/data/picture.php'))('art_front'))
<div class="nv-page nv-home">
    <section @class(['nv-hero', 'has-photo' => $front])>
        <div class="nv-dawn" aria-hidden="true"><i data-nv-aurora></i></div>
        <div>
            @if(theme('hero_badge', ''))<p class="nv-chips"><span>{{ theme('hero_badge') }}</span></p>@endif
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            <div class="nv-intro">{!! $text !!}</div>
            <p class="nv-acts">
                @if($shopLocked)
                <a class="nv-btn" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <a class="nv-btn" href="{{ $plansUrl }}">{{ $button }}</a>
                @endif
                @if($user)
                <a class="nv-btn is-quiet" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)
                <a class="nv-btn is-quiet" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                @endif
            </p>
        </div>
        @if($front)<img class="nv-photo" src="{{ $front }}" alt="" decoding="async">@endif
    </section>
{!! (require base_path('themes/paywarr/data/region.php'))('home.hero') !!}    {!! hook('pages.home.top') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.main') !!}
    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <div data-pw-block="plans" id="subscriptions">
        @foreach($shelves as $shelf)
        <section class="nv-band">
            <h2>{{ count($shelves) > 1 || $shelf['description'] ? $shelf['name'] : __($o . 'plans_title') }}</h2>
            @if($shelf['description'])<div class="nv-prose">{!! $shelf['description'] !!}</div>@endif
            @if(count($shelf['products']) === 1)<x-offer class="nv-pane" :product="$shelf['products'][0]" :level="3" main="nv-btn" quiet="nv-btn is-quiet" link="nv-link" />@elseif($shelf['products'])<x-plans :count="count($shelf['products'])">@foreach($shelf['products'] as $product)<x-plan data-pw-product :product="$product" :among="$shelf['products']" :group="$loop->parent->index" style="--nv-k: {{ $loop->index }}" />@endforeach</x-plans>@endif
            @if($shelf['groups'])<div class="nv-doors">@foreach($shelf['groups'] as $group)<x-door :name="$group['name']" :text="strip_tags($group['description'])" :url="$group['url']" />@endforeach</div>@endif
        </section>
        @endforeach
    </div>
    @endif
    @elseif($block === 'guide')
    <section data-pw-block="guide" class="nv-band"><h2>{{ __($o . 'steps_title') }}</h2><x-steps /></section>
    @else
    <section data-pw-block="faq" class="nv-band nv-ask"><h2>{{ __($h . 'faq_title') }}</h2><div>@foreach($faq as $item)<details @if($loop->first) open @endif><summary>{{ $item['question'] }}<x-ri-add-line aria-hidden="true" /></summary><p>{{ $item['answer'] }}</p></details>@endforeach</div></section>
    @endif
    @endforeach
    {!! hook('pages.home') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.end') !!}
</div>
