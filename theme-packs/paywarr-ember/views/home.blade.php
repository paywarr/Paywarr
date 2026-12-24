@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- Ember names no trade: neutral words stand in until the shop fills in the theme fields. --}}
@php($titleHtml = theme('hero_title', '') ? $titleHtml : e(__($o . 'hero_title')))
@php($text = theme('home_page_text', '') ? $text : e(__($o . 'hero_text')))
@php($button = theme('hero_button', '') ?: __($o . 'hero_button'))
@php($faq = $types ? $faq : __($o . 'faq'))
@php($desk = collect($shelves)->flatMap(fn ($shelf) => $shelf['products'])->filter(fn ($product) => $product['available'])->take(4)->values())
@php($chosen = $desk->firstWhere('popular', true)['id'] ?? $desk[min(1, max(0, $desk->count() - 1))]['id'] ?? null)
@php($front = (require base_path('themes/paywarr/data/picture.php'))('art_front'))
<div class="em-home">
    <section class="em-hero em-page">
        <div class="em-hello">
            @if(theme('hero_badge', ''))<p class="em-st" data-tone="info">{{ theme('hero_badge') }}</p>@endif
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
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
        <div class="em-show">
            @if($front)<img class="em-front" src="{{ $front }}" alt="" decoding="async">@endif
            @if($desk->isNotEmpty())
            {{-- The first plans, one at a time: the choice is plain HTML and nothing is saved. --}}
            <div class="em-stack"><fieldset class="em-card em-desk" style="--em-n: {{ $desk->count() }}">
                <legend class="sr-only">{{ __($o . 'plans_title') }}</legend>
                @foreach($desk as $product)
                <label class="em-tab"><input class="sr-only" type="radio" name="em-desk" value="{{ $product['id'] }}" autocomplete="off" @checked($product['id'] === $chosen)><span>{{ $product['name'] }}</span></label>
                <div class="em-pane">
                    <span class="em-id"><x-mark :name="$product['name']" :src="$product['image']" :key="$product['id']" /><b class="em-name">{{ $product['name'] }}</b></span>
                    <p class="em-price"><b>{{ $product['price'] }}</b> <small>{{ $product['period'] }}</small></p>
                    @if($product['features'])<p class="em-mut">{{ implode(', ', array_slice($product['features'], 0, 4)) }}</p>@endif
                    <a class="em-btn is-wide" href="{{ $product['url'] }}" wire:navigate>{{ __($h . 'details') }}<span class="sr-only"> {{ $product['name'] }}</span></a>
                </div>
                @endforeach
            </fieldset></div>
            @elseif(!$front)
            <x-plate :name="config('app.name')" aria-hidden="true" />
            @endif
        </div>
    </section>
    <div class="em-page">
        {!! hook('pages.home.top') !!}
        @foreach($blocks as $block)
        @if($block === 'plans' && $shelves)
        <div id="subscriptions">
            @foreach($shelves as $shelf)
            <section class="em-sec">
                <h2>{{ count($shelves) > 1 || $shelf['description'] ? $shelf['name'] : __($o . 'plans_title') }}</h2>
                @if($shelf['description'])<div class="em-prose">{!! $shelf['description'] !!}</div>@endif
                <div class="em-plans" style="--em-n: {{ max(2, min(4, count($shelf['products']))) }}">@foreach($shelf['products'] as $product)<x-plan data-pw-product :product="$product" style="--em-k: {{ min($loop->index, 8) }}" />@endforeach</div>
                @foreach($shelf['groups'] as $group)
                <a class="em-card em-tile" href="{{ $group['url'] }}" wire:navigate><span><b>{{ $group['name'] }}</b><small>{{ strip_tags($group['description']) }}</small></span><x-ri-arrow-right-line aria-hidden="true" /></a>
                @endforeach
            </section>
            @endforeach
        </div>
        @elseif($block === 'guide')
        <section class="em-sec"><h2>{{ __($o . 'steps_title') }}</h2><ol class="em-card em-way">@foreach(__($o . 'steps') as $step)<li>{{ $step }}</li>@endforeach</ol></section>
        @elseif($block === 'faq')
        <section class="em-sec em-ask"><h2>{{ __($h . 'faq_title') }}</h2><div class="em-card">@foreach($faq as $item)<details @if($loop->first) open @endif><summary>{{ $item['question'] }}<x-ri-add-line aria-hidden="true" /></summary><p>{{ $item['answer'] }}</p></details>@endforeach</div></section>
        @endif
        @endforeach
        {!! hook('pages.home') !!}
    </div>
</div>
