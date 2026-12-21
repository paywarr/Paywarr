@php(extract((require base_path('themes/paywarr/data/storefront.php'))($categories)))
@php($h = 'paywarr-theme::home.')
@php($picture = (require base_path('themes/paywarr/data/picture.php'))('art_front'))
@php($featured = collect($shelves)->pluck('products')->flatten(1)->sortByDesc('popular')->values()->all())
@php($continuing = (require base_path('themes/paywarr/data/continuing.php'))())
<div class="sx-home">
    <section class="sx-premiere">
        <x-backdrop :image="$picture" :still="0" />
        <div class="sx-premiere-copy">
            <p class="sx-eyebrow">{{ $badge }}</p>
            <h1 data-pw-headline>{!! $titleHtml !!}</h1>
            @if($featured)<p class="sx-facts"><b>{{ $featured[0]['price'] }}</b><span>{{ $featured[0]['period'] }}</span>@foreach(array_slice($featured[0]['features'], 0, 2) as $feature)<span>{{ $feature }}</span>@endforeach</p>@endif
            <div class="sx-prose">{!! $text !!}</div>
            @if($shopLocked)
            <a class="sx-btn" href="{{ $user ? route('extensions.wizarr.discord') : route('login') }}" wire:navigate>{{ __($h . ($user ? 'locked_connect' : 'locked_login')) }}</a>
            @else
            <div class="sx-buttons">
                <a class="sx-btn" href="{{ $plansUrl }}"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M4 2.5v11l9-5.5z" /></svg>{{ $button }}</a>
                @foreach($watch as $link)<a class="sx-btn is-glass" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }}</a>@endforeach
                @guest<a class="sx-btn is-glass" href="{{ route('login') }}" wire:navigate>{{ __($h . 'sign_in') }}</a>@endguest
            </div>
            @endif
        </div>
        @if($featured && !$shopLocked)
        <a class="sx-upnext" href="{{ $featured[0]['url'] }}" wire:navigate>
            @if($featured[0]['image'])<img src="{{ $featured[0]['image'] }}" alt="">@else<x-still :nr="$featured[0]['id']" />@endif
            <span><small>{{ __($h . 'next_up') }}</small><b>{{ $featured[0]['name'] }}</b>{{ $featured[0]['price'] }} {{ $featured[0]['period'] }}</span>
        </a>
        @endif
    </section>
    <div class="sx-shelf sx-hooks">{!! hook('pages.home.top') !!}</div>
    @if($continuing)
    <section class="sx-shelf">
        <header class="sx-shelf-head"><h2>{{ __($h . 'continue_title') }}</h2><a href="{{ route('services') }}" wire:navigate>{{ __('common.button.view_all') }}</a></header>
        <div class="sx-episodes">
            @foreach($continuing as $service)
            <a class="sx-episode" href="{{ $service['url'] }}" wire:navigate>
                <span class="sx-episode-art">@if($service['image'])<img src="{{ $service['image'] }}" alt="" loading="lazy">@else<x-still :nr="$service['product']" />@endif<i class="sx-play"></i></span>
                <span class="sx-bar" role="progressbar" aria-label="{{ __($h . 'period_used') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $service['progress'] }}"><i style="width: {{ $service['progress'] }}%"></i></span>
                <b>{{ $service['title'] }}</b>
                <small>{{ $service['status'] }}@if($service['renews']) · {{ __($h . 'renews', ['date' => $service['renews']]) }}@endif</small>
            </a>
            @endforeach
        </div>
    </section>
    @endif
    @foreach($blocks as $block)
    @if($block === 'plans')
    <div id="subscriptions">
        @foreach($shelves as $shelf)
        <section class="sx-shelf">
            <header class="sx-shelf-head"><h2>{{ $shelf['name'] }}</h2>@if($shelf['description'])<span>{{ strip_tags($shelf['description']) }}</span>@endif</header>
            <div class="sx-rail" tabindex="0" role="region" aria-label="{{ $shelf['name'] }}">
                @foreach($shelf['products'] as $product)<x-title :product="$product" data-pw-product />@endforeach
                @foreach($shelf['groups'] as $group)<a class="sx-collection" href="{{ $group['url'] }}" wire:navigate><b>{{ $group['name'] }}</b><span>{{ strip_tags($group['description']) }}</span><em>{{ __('common.button.view_all') }}</em></a>@endforeach
            </div>
        </section>
        @endforeach
        @if(count($categories) > 1)
        <nav class="sx-mood" aria-labelledby="sx-mood">
            <h2 id="sx-mood">{{ __($h . 'mood_title') }}</h2>
            <div class="sx-chips">@foreach($categories as $category)<a href="{{ route('category.show', ['category' => $category->slug]) }}" wire:navigate>{{ $category->name }}</a>@endforeach</div>
        </nav>
        @endif
    </div>
    @elseif($block === 'guide')
    <section class="sx-shelf sx-how">
        @if($steps)<h2>{{ __($h . 'steps_title') }}</h2><ol>@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol>@endif
        <h2>{{ __($h . 'apps_title') }}</h2>
        <p>{{ __($h . 'apps_text') }}</p>
        @if($types)<ul>@foreach($types as $type)<li><b>{{ ucfirst($type) }}</b>{{ __($h . 'devices')[$type] }}</li>@endforeach</ul>@endif
    </section>
    @else
    <section class="sx-shelf sx-faq">
        <h2>{{ __($h . 'faq_title') }}</h2>
        @foreach($faq as $item)<details><summary>{{ $item['question'] }}</summary><p>{{ $item['answer'] }}</p></details>@endforeach
    </section>
    @endif
    @endforeach
    <div class="sx-shelf sx-hooks">{!! hook('pages.home') !!}</div>
</div>
