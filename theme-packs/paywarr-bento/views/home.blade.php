@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
<div class="bn-page">
    <div class="bn-grid">
        <section class="bn-tile bn-hello"><x-blocks :posters="$posters" />
            <p>{{ $badge }}</p>
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
        </section>
        <section class="bn-tile is-sun bn-pitch">
            <div class="bn-prose">{!! $text !!}</div>
            @if($shopLocked)<a class="bn-button is-ink" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
            @else<a class="bn-button is-ink" href="{{ $plansUrl }}">{{ $button }}</a>@endif
            <x-art kind="popcorn" />
        </section>
        <section class="bn-tile is-ink bn-me">
            @if($user)
            <h2>{{ __($h . 'welcome_back', ['name' => $user->first_name ?: $user->name]) }}</h2>
            <p>@foreach($watch as $link)<a class="bn-button" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }}</a> @endforeach<a class="bn-button is-white" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a></p>
            @else
            <h2>{{ __($h . 'member_title') }}</h2>
            <p><a class="bn-button is-white" href="{{ route('login') }}" wire:navigate>{{ __($h . 'sign_in') }}</a>@if($mayRegister) <a class="bn-plain" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>@endif</p>
            @endif
        </section>
    </div>
    {!! hook('pages.home.top') !!}
    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <section data-pw-block="plans" id="subscriptions" class="bn-shop">
        @foreach($shelves as $shelf)
        <div class="bn-shelf">
        <div class="bn-shop-head"><h2>{{ $shelf['name'] }}</h2><div class="bn-prose">{!! $shelf['description'] !!}</div></div>
        <div class="bn-plans">
            @foreach($shelf['products'] as $product)<x-plan :product="$product" data-pw-product />@endforeach
            @foreach($shelf['groups'] as $group)<a class="bn-tile bn-group" href="{{ $group['url'] }}" wire:navigate><h3>{{ $group['name'] }}</h3><div class="bn-prose">{!! strip_tags($group['description']) !!}</div><span class="bn-plain">{{ __('common.button.view_all') }}</span></a>@endforeach
        </div>
        </div>
        @endforeach
    </section>
    @endif
    @elseif($block === 'guide')
    <div data-pw-block="guide" class="bn-grid bn-about">
        <section class="bn-tile bn-devices"><h2>{{ __($h . 'apps_title') }}</h2><p>{{ __($h . 'apps_text') }}</p>
            <div class="bn-icons" aria-hidden="true"><x-ri-tv-2-fill /><x-ri-macbook-fill /><x-ri-tablet-fill /><x-ri-smartphone-fill /></div>
            @foreach($types as $type)<p><b>{{ ucfirst($type) }}</b> {{ __($h . 'devices')[$type] }}</p>@endforeach
        </section>
        @if($steps)
        <section class="bn-tile is-blue bn-steps"><h2>{{ __($h . 'steps_title') }}</h2><ol>@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol></section>
        @endif
    </div>
    @else
    <div data-pw-block="faq" class="bn-grid bn-about">
        <h2 class="bn-sub">{{ __($h . 'faq_title') }}</h2>
        @foreach($faq as $item)<section class="bn-tile bn-answer"><h3>{{ $item['question'] }}</h3><p>{{ $item['answer'] }}</p></section>@endforeach
    </div>
    @endif
    @endforeach
    {!! hook('pages.home') !!}
</div>
