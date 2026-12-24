@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- Nova names no trade: neutral words stand in until the shop fills in the theme fields. --}}
@php($titleHtml = theme('hero_title', '') ? $titleHtml : e(__($o . 'hero_title')))
@php($text = theme('home_page_text', '') ? $text : e(__($o . 'hero_text')))
@php($button = theme('hero_button', '') ?: __($o . 'hero_button'))
@php($all = collect($shelves)->flatMap(fn ($shelf) => $shelf['products']))
@php($feature = $all->count() > 3 ? $all->firstWhere('popular', true) : null)
<div class="nv-home">
    <section class="nv-hero nv-front">
        <div class="nv-scene"><x-picture :src="(require base_path('themes/paywarr/data/picture.php'))('art_front')" key="snow" :lazy="false" /><i class="nv-beam"></i></div>
        <div class="nv-wrap">
            @if(theme('hero_badge', ''))<p class="nv-tag">{{ theme('hero_badge') }}</p>@endif
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            <div class="nv-lead">{!! $text !!}</div>
            <div class="nv-acts">
                @if($shopLocked)
                <a class="nv-btn is-main" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else
                <a class="nv-btn is-main" href="{{ $plansUrl }}">{{ $button }}</a>
                @endif
                @if($user)
                <a class="nv-btn" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)
                <a class="nv-btn" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>
                @endif
            </div>
        </div>
    </section>
    <div class="nv-wrap">
        {!! hook('pages.home.top') !!}

        @foreach($blocks as $block)
        @if($block === 'plans')
        @if($shelves)
        <div id="subscriptions" class="nv-shelves">
            @foreach($shelves as $shelf)
            @php($cards = array_values(array_filter($shelf['products'], fn ($product) => $product['id'] !== ($feature['id'] ?? null))))
            <section class="nv-sec">
                <header><h2>{{ count($shelves) > 1 || $shelf['description'] ? $shelf['name'] : __($o . 'plans_title') }}</h2></header>
                @if($shelf['description'])<div class="nv-prose nv-under">{!! $shelf['description'] !!}</div>@endif
                <div class="nv-grid {{ count($cards) < 3 ? 'is-two' : '' }}">@foreach($cards as $product)<x-product-card data-pw-product :product="$product" style="--nv-k: {{ min($loop->index, 8) }}" />@endforeach</div>
                @if($shelf['groups'])
                <div class="nv-tiles">
                    @foreach($shelf['groups'] as $group)
                    <a class="nv-pane nv-tile" href="{{ $group['url'] }}" wire:navigate><span><b>{{ $group['name'] }}</b><small>{{ strip_tags($group['description']) }}</small></span><x-ri-arrow-right-line class="nv-i" aria-hidden="true" /></a>
                    @endforeach
                </div>
                @endif
            </section>
            @endforeach
            @if($feature)<x-feature data-pw-product :product="$feature" />@endif
        </div>
        @endif

        @elseif($block === 'guide')
        <section class="nv-sec nv-how">
            <h2>{{ __($o . 'steps_title') }}</h2>
            <ol>@foreach(__($o . 'steps') as $step)<li><i aria-hidden="true">{{ $loop->iteration }}</i><p>{{ $step }}</p></li>@endforeach</ol>
        </section>

        @else
        <section class="nv-sec nv-split">
            <h2>{{ __($h . 'faq_title') }}</h2>
            <div class="nv-faq">@foreach($faq as $item)<details @if($loop->first) open @endif><summary>{{ $item['question'] }}<x-ri-add-line class="nv-i" aria-hidden="true" /></summary><p>{{ $item['answer'] }}</p></details>@endforeach</div>
        </section>
        @endif
        @endforeach
        {!! hook('pages.home') !!}
    </div>
</div>
