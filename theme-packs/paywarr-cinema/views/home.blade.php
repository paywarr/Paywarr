@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
<div class="cn-home">
    <section class="cn-hero">
        <x-scene :screen="[0, 1, 5, 7]" />
        <div class="cn-hero-text">
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            <div class="cn-hero-side">
                <p class="cn-hero-line">{{ $badge }}</p>
                <div class="cn-prose">{!! $text !!}</div>
                @if($shopLocked)
                <a class="cn-button" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <div class="cn-row"><a class="cn-button" href="{{ $plansUrl }}">{{ $button }}</a>
                    @foreach($watch as $link)<a class="cn-button is-ghost" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }}</a>@endforeach
                    @guest<a class="cn-button is-ghost" href="{{ route('login') }}" wire:navigate>{{ __($h . 'sign_in') }}</a>@endguest
                </div>
                @endif
            </div>
        </div>
    </section>
    <div class="cn-wide">{!! hook('pages.home.top') !!}</div>
    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <div data-pw-block="plans" id="subscriptions" class="cn-shelves">
        @foreach($shelves as $shelf)
        <section>
            <header class="cn-wide cn-shelf-head"><h2>{{ $shelf['name'] }}</h2><div class="cn-prose">{!! $shelf['description'] !!}</div></header>
            <div class="cn-reel" tabindex="0" role="region" aria-label="{{ $shelf['name'] }}">
                @foreach($shelf['products'] as $product)<x-poster :product="$product" data-pw-product />@endforeach
                @foreach($shelf['groups'] as $group)
                <a class="cn-poster is-group" href="{{ $group['url'] }}" wire:navigate><h3>{{ $group['name'] }}</h3><div class="cn-prose">{!! strip_tags($group['description']) !!}</div><span>{{ __('common.button.view_all') }}</span></a>
                @endforeach
            </div>
        </section>
        @endforeach
    </div>
    @endif
    @elseif($block === 'guide')
    @if($steps)
    <section data-pw-block="guide" class="cn-wide cn-leader">
        <h2>{{ __($h . 'steps_title') }}</h2>
        <ol>@foreach($steps as $step)<li><span>{{ $step }}</span></li>@endforeach</ol>
    </section>
    @endif
    <section class="cn-screens cn-wide"><div class="cn-sign"><div class="cn-sign-board">
        <h2>{{ __($h . 'apps_title') }}</h2>
        <div class="cn-sign-text"><p>{{ __($h . 'apps_text') }}</p>
        @if($types)<ul>@foreach($types as $type)<li>{{ ucfirst($type) }}: {{ __($h . 'devices')[$type] }}</li>@endforeach</ul>@endif</div>
    </div></div></section>
    @else
    <section data-pw-block="faq" class="cn-wide cn-faq">
        <h2>{{ __($h . 'faq_title') }}</h2>
        <dl>@foreach($faq as $item)<div><dt>{{ $item['question'] }}</dt><dd>{{ $item['answer'] }}</dd></div>@endforeach</dl>
    </section>
    @endif
    @endforeach
    <div class="cn-wide">{!! hook('pages.home') !!}</div>
</div>
