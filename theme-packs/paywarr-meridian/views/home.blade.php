@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- Meridian names no trade: its own words stand in until the shop fills in the theme fields. --}}
@php($badge = theme('hero_badge', '') ?: __($o . 'hero_badge'))
@php($titleHtml = theme('hero_title', '') ? $titleHtml : e($sellsWatching ? __('paywarr-theme::home.badge') : __($o . 'hero_title')))
@php($text = theme('home_page_text', '') || $sellsWatching ? $text : e(__($o . 'hero_text')))
@php($button = theme('hero_button', '') || $sellsWatching ? $button : __($o . 'hero_button'))
@php($all = collect($shelves)->flatMap(fn ($shelf) => $shelf['products']))
@php($feature = $all->firstWhere('popular', true) ?? $all->values()->get(0))
<div class="mr-page mr-home">
    <section class="mr-hero">
        <div class="mr-hero-text mr-rise">
            <p class="mr-eyebrow"><span class="mr-pulse" aria-hidden="true"></span>{{ $badge }}</p>
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            <div class="mr-lead">{!! $text !!}</div>
            <div class="mr-actions">
                @if($shopLocked)
                <a class="mr-button" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <a class="mr-button" href="{{ $plansUrl }}">{{ $button }}</a>
                @endif
                @if($user)
                <a class="mr-button is-ghost" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)
                <a class="mr-button is-ghost" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                @endif
            </div>
            <p class="mr-assure"><x-ri-shield-check-line class="size-4" aria-hidden="true" />{{ __($o . 'secure') }}</p>
        </div>
        @if($feature)
        {{-- The plans as orbits around the one the shop puts forward; the list beside names them. --}}
        @php($orbits = $all->reject(fn ($p) => $p['id'] === $feature['id'])->take(4)->values())
        <div class="mr-orbit mr-rise" style="--i: 2">
            <svg viewBox="0 0 500 500" fill="none" aria-hidden="true">
                <circle class="is-core" cx="250" cy="250" r="138" />
                @foreach($orbits as $other)
                @php($r = 160 + $loop->index * 24)
                <g style="--at: {{ -35 + $loop->index * 97 }}deg; --t: {{ 150 + $loop->index * 50 }}s" data-ring="{{ ($loop->index + 1) % 4 }}"><circle cx="250" cy="250" r="{{ $r }}" /><circle class="is-body" cx="250" cy="{{ 250 - $r }}" r="8" /></g>
                @endforeach
            </svg>
            <article>
                @if($feature['popular'])<span class="mr-tag">{{ __($h . 'popular') }}</span>@endif
                <h2>{{ $feature['name'] }}</h2>
                <p class="mr-amount"><strong>{{ $feature['price'] }}</strong><span>{{ $feature['period'] }}</span></p>
                @if($feature['available'])<a class="mr-button is-small" href="{{ $feature['buy'] }}" wire:navigate>{{ __($h . 'choose') }}<span class="sr-only"> {{ $feature['name'] }}</span></a>@endif
            </article>
        </div>
        @if($orbits->isNotEmpty())
        <ul class="mr-orbits mr-rise" style="--i: 3">@foreach($orbits as $other)<li><a href="{{ $other['url'] }}" wire:navigate><i data-ring="{{ ($loop->index + 1) % 4 }}" aria-hidden="true"></i><span>{{ $other['name'] }}</span><b>{{ $other['price'] }}<small>{{ $other['period'] }}</small></b></a></li>@endforeach</ul>
        @endif
        @endif
    </section>

{!! (require base_path('themes/paywarr/data/region.php'))('home.hero') !!}    {!! hook('pages.home.top') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.main') !!}

    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <section data-pw-block="plans" id="subscriptions" class="mr-section">
        <header class="mr-section-head"><h2>{{ __($o . 'plans_title') }}</h2></header>
        @foreach($shelves as $shelf)
        <div class="mr-shelf">
            @if(count($shelves) > 1 || $shelf['description'])
            <header class="mr-shelf-head"><h3>{{ $shelf['name'] }}</h3>@if($shelf['description'])<div class="mr-prose">{!! $shelf['description'] !!}</div>@endif</header>
            @endif
            @if(count($shelf['products']) === 1)
            <x-offer class="mr-one" :product="$shelf['products'][0]" :level="4" main="mr-button" quiet="mr-button is-ghost" link="mr-text-link" />
            @else
            <div class="mr-compare">
                @foreach($shelf['products'] as $product)
                <article class="mr-option mr-rise {{ $product['popular'] ? 'is-popular' : '' }}" style="--i: {{ $loop->index + 1 }}" data-pw-product x-data x-on:pointermove="const r = $el.getBoundingClientRect(); $el.style.setProperty('--mx', ($event.clientX - r.left) + 'px'); $el.style.setProperty('--my', ($event.clientY - r.top) + 'px'); $el.style.setProperty('--tx', (($event.clientX - r.left) / r.width - .5).toFixed(3)); $el.style.setProperty('--ty', (($event.clientY - r.top) / r.height - .5).toFixed(3))" x-on:pointerleave="$el.style.setProperty('--tx', 0); $el.style.setProperty('--ty', 0)">
                    <header>
                        <h4><a href="{{ $product['url'] }}" wire:navigate>{{ $product['name'] }}</a></h4>
                        @if($product['popular'])<span class="mr-tag">{{ __($h . 'popular') }}</span>@endif
                    </header>
                    <p class="mr-amount"><strong>{{ $product['price'] }}</strong><span>{{ $product['period'] }}</span></p>
                    @if($product['trial'])<p class="mr-note">{{ __($h . 'trial', ['days' => $product['trial']]) }}</p>@endif
                    @if($product['description'])<div class="mr-prose">{!! $product['description'] !!}</div>@endif
                    @if($product['features'])<ul class="mr-checks">@foreach($product['features'] as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
                    <div class="mr-option-foot">
                        @if($product['available'])
                        <a class="mr-button {{ $product['popular'] ? '' : 'is-ghost' }}" href="{{ $product['buy'] }}" wire:navigate>{{ __($h . 'choose') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
                        @else
                        <span class="mr-muted">{{ __($h . 'sold_out') }}</span>
                        @if($product['waitlist'])<a class="mr-button is-ghost" href="{{ $product['url'] }}" wire:navigate>{{ $product['waitlist'] }}<span class="sr-only"> {{ $product['name'] }}</span></a>@endif
                        @endif
                    </div>
                </article>
                @endforeach
            </div>
            @endif
            @if($shelf['groups'])
            <div class="mr-rows">
                @foreach($shelf['groups'] as $group)
                <a class="mr-row" href="{{ $group['url'] }}" wire:navigate><strong>{{ $group['name'] }}</strong><span class="mr-muted">{{ strip_tags($group['description']) }}</span><span class="mr-arrow" aria-hidden="true">→</span></a>
                @endforeach
            </div>
            @endif
        </div>
        @endforeach
    </section>
    @endif

    @elseif($block === 'guide')
    <section data-pw-block="guide" class="mr-section mr-guide">
        <h2>{{ __($o . 'steps_title') }}</h2>
        <ol class="mr-steps">@foreach(__($o . 'steps') as $step)<li class="mr-rise" style="--i: {{ $loop->index }}">{{ $step }}</li>@endforeach</ol>
    </section>

    @else
    <section data-pw-block="faq" class="mr-section mr-faq">
        <h2>{{ __($h . 'faq_title') }}</h2>
        <div>@foreach($faq as $item)<details><summary>{{ $item['question'] }}</summary><p>{{ $item['answer'] }}</p></details>@endforeach</div>
    </section>
    @endif
    @endforeach
    {!! hook('pages.home') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.end') !!}
</div>
