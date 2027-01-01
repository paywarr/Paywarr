@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($o = 'paywarr-theme::overview.')
{{-- The shop's own words when it has written some; else words that fit any trade. --}}
@php($titleHtml = theme('hero_title', '') ? $titleHtml : e($sellsWatching ? __('paywarr-theme::home.badge') : __($o . 'front.title', ['name' => config('app.name')])))
@php($text = theme('home_page_text', '') || $sellsWatching ? $text : e(__($o . 'front.text')))
@php($button = theme('hero_button', '') || $sellsWatching ? $button : __($o . 'hero_button'))
@php($badge = theme('hero_badge', ''))
@php($all = collect($shelves)->flatMap(fn ($shelf) => $shelf['products'])->values())
@php($art = (require base_path('themes/paywarr/data/picture.php'))('art_front'))
{{-- The plan beside the welcome: the popular one, or one with a picture to show. --}}
@php($seen = $all->filter(fn ($product) => $product['image']))
@php($star = $seen->firstWhere('popular', true) ?? ($posters || $art ? null : $seen->values()->get(0)) ?? $all->firstWhere('popular', true) ?? $all->get(0))
@php($grace = max(0, (int) config('settings.cronjob_order_suspend', 2)))
<div class="pd-page pd-front">
    <section class="pd-lead {{ $star || $art ? '' : 'is-alone' }}">
        <div>
            @if($badge)<p class="pd-badge">{{ $badge }}</p>@endif
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            <div class="pd-lead-text">{!! $text !!}</div>
            <div class="pd-acts">
                @if($shopLocked)<a class="pd-btn is-main" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
                @else<a class="pd-btn is-main" href="{{ $plansUrl }}">{{ $button }}</a>@endif
                @if($user)<a class="pd-btn" href="{{ route('dashboard') }}" wire:navigate>{{ __($h . 'to_dashboard') }}</a>
                @elseif($mayRegister)<a class="pd-btn" href="{{ route('register') }}" wire:navigate>{{ __($h . 'create_account') }}</a>@endif
            </div>
        </div>
        @if($star || $art)
        <div class="pd-show">
            <div class="pd-show-art" aria-hidden="true">@if($art)<img class="pd-show-own" src="{{ $art }}" alt="">@elseif(count($posters) >= 3)<div class="pd-fan">@foreach(array_slice($posters, 0, 5) as $i => $src)<img src="{{ $src }}" alt="" style="--k: {{ $i }}" loading="lazy" onerror="this.remove()">@endforeach</div>@elseif($star['image'] ?? null)<img class="pd-show-own" src="{{ $star['image'] }}" alt="">@else<x-ri-stack-line />@endif</div>
            @if($star)<a class="pd-show-cap" href="{{ $star['url'] }}" wire:navigate><span><b>{{ $star['name'] }}</b><small>{{ implode(', ', array_slice($star['features'], 0, 3)) }}</small></span><span><b class="pd-nr">{{ $star['price'] }}</b> <small>{{ $star['period'] }}</small></span></a>@endif
        </div>
        @endif
    </section>
{!! (require base_path('themes/paywarr/data/region.php'))('home.hero') !!}    {!! hook('pages.home.top') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.main') !!}
    @foreach($blocks as $block)
    @if($block === 'plans')
    @if($shelves)
    <section data-pw-block="plans" id="subscriptions" class="pd-choose" aria-labelledby="pd-plans" x-data="{ on: 0 }">
        <h2 id="pd-plans">{{ __($o . 'plans_title') }}</h2>
        @if(count($shelves) > 1)<div class="pd-seg is-cats" role="group" aria-labelledby="pd-plans">@foreach($shelves as $shelf)<button type="button" x-on:click="on = {{ $loop->index }}" x-bind:aria-pressed="(on === {{ $loop->index }}).toString()" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $shelf['name'] }}</button>@endforeach</div>@endif
        @foreach($shelves as $shelf)
        <div x-show="on === {{ $loop->index }}" @unless($loop->first) x-cloak @endunless>
            @if($shelf['description'])<div class="pd-prose">{!! $shelf['description'] !!}</div>@endif
            @if(count($shelf['products']) === 1)<x-offer class="pd-card" :product="$shelf['products'][0]" :level="3" main="pd-btn is-main" quiet="pd-btn" link="pd-link" />@else<div class="pd-plans">@foreach($shelf['products'] as $product)<x-plan data-pw-product :product="$product" />@endforeach</div>@endif
            @if($shelf['groups'])<ul class="pd-card pd-rows">@foreach($shelf['groups'] as $group)<li><a class="pd-row-link" href="{{ $group['url'] }}" wire:navigate><span class="pd-grow"><b>{{ $group['name'] }}</b><small>{{ strip_tags($group['description']) }}</small></span><x-ri-arrow-right-s-line aria-hidden="true" /></a></li>@endforeach</ul>@endif
        </div>
        @endforeach
    </section>
    @endif
    @elseif($block === 'guide')
    <section data-pw-block="guide" class="pd-how" aria-labelledby="pd-how">
        <h2 id="pd-how">{{ __($o . 'front.how') }}</h2>
        <div>
            <section><x-ri-calendar-line aria-hidden="true" /><h3>{{ __($o . 'front.day') }}</h3><p>{{ __($o . 'front.day_text') }}</p></section>
            <section><x-ri-bill-line aria-hidden="true" /><h3>{{ __($o . 'front.late') }}</h3><p>{{ trans_choice($o . 'front.late_text', $grace, ['count' => $grace]) }}</p></section>
            @unless(config('settings.tickets_disabled', false))<section><x-ri-chat-3-line aria-hidden="true" /><h3>{{ __($o . 'front.help') }}</h3><p>{{ __($o . 'front.help_text') }}</p></section>@endunless
        </div>
    </section>
    @else
    <section data-pw-block="faq" class="pd-faq" aria-labelledby="pd-faq">
        <h2 id="pd-faq">{{ __($h . 'faq_title') }}</h2>
        <div class="pd-card">@foreach(($types ? $faq : __($o . 'faq')) as $item)<details><summary>{{ $item['question'] }}</summary><p>{{ $item['answer'] }}</p></details>@endforeach</div>
    </section>
    @endif
    @endforeach
    {!! hook('pages.home') !!}{!! (require base_path('themes/paywarr/data/region.php'))('home.end') !!}
</div>
