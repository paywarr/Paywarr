{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.media', $media) !!}{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). Each part goes to its place on Home; one that nothing gave is left out. --}}
@php($media += ['playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null, 'states' => [], 'streams' => 0])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($w = require base_path('themes/paywarr/data/media-words.php'))
@php(require base_path('themes/paywarr/data/texts.php'))
@php($shelves = $media['shelves'] + ['continue' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($plays = $media['states']['plays'] ?? ['state' => null, 'at' => null])
@php($month = ($media['stats']['windows']['last_30']['plays'] ?? 0) > 0 ? $media['stats']['windows']['last_30'] : null)
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(6))
@php($lit = array_slice($shelves['continue'], 0, 5))
@if($lit)
<div data-place="pd-continue">
<section class="pd-film" aria-labelledby="pd-go" x-data="{ lit: 0 }">
    <h2 class="sr-only" id="pd-go">{{ $t('Continue watching') }}</h2>
    <div class="pd-film-back" aria-hidden="true">@foreach($lit as $i => $item)
        @if($image = ($item['backdrop'] ?? '') ?: ($item['src'] ?? ''))
            <img src="{{ $image }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="(max-width: 60rem) 100vw, 1100px" @endif alt="" @if($i) loading="lazy" @endif decoding="async" referrerpolicy="no-referrer" onerror="this.srcset ? this.removeAttribute('srcset') : this.remove()" x-bind:class="lit === {{ $i }} && 'is-lit'" @class(['is-lit' => $i === 0])>
        @endif
    @endforeach</div>
    @foreach($lit as $i => $item)
    @php($now = $w['item']($item))
    <div class="pd-film-now" x-show="lit === {{ $i }}" @if($i) x-cloak @endif>
        <h3>{{ $now['name'] }}</h3>
        <p>{{ implode(', ', array_filter([$now['part'], $now['left'], $item['server'] ?? ''])) }}</p>
        <span class="pd-prog" role="img" aria-label="{{ __(':percent % seen', ['percent' => $now['percent']]) }}"><i style="width: {{ $now['percent'] }}%"></i></span>
        @if($now['button'])<a class="pd-btn" href="{{ $item['url'] }}" target="_blank" rel="noopener"><x-ri-play-fill aria-hidden="true" />{{ $now['button'] }}</a>@endif
    </div>
    @endforeach
    @if(count($lit) > 1)
    <div class="pd-reel" role="group" aria-label="{{ __('All you have started') }}">
        @foreach($lit as $i => $item)
        @php($now = $w['item']($item))
        <button type="button" x-on:click="lit = {{ $i }}" x-bind:aria-pressed="(lit === {{ $i }}).toString()" aria-pressed="{{ $i ? 'false' : 'true' }}"><x-poster :src="$item['src']" /><span class="pd-grow"><b>{{ $now['name'] }}</b><small>{{ $now['left'] }}</small></span></button>
        @endforeach
    </div>
    @endif
</section>
</div>
@elseif(in_array($plays['state'], ['away'], true))
<div data-place="pd-continue"><x-state class="pd-card" kind="away" /></div>
@endif
@if($media['playing'])
<div data-place="pd-playing"><section class="pd-card" aria-labelledby="pd-live">
    <header class="pd-ch"><h2 id="pd-live">{{ $t('Playing now') }}</h2>@if($media['streams'])<span class="pd-soft">{{ __(':count of :all streams', ['count' => min(count($media['playing']), $media['streams']), 'all' => $media['streams']]) }}</span>@endif</header>
    <ul class="pd-rows">@foreach($media['playing'] as $stream)<li><span class="pd-grow"><b>{{ $stream['title'] }}</b>@if($stream['episode']) {{ $stream['episode'] }}@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small>@if($stream['percent'] !== null)<span class="pd-meter" aria-hidden="true"><i style="width: {{ $stream['percent'] }}%"></i></span>@endif</span>@include('parts.media.stop')</li>@endforeach</ul>
</section></div>
@endif
@if($month || $media['requests'] !== null || $followed->isNotEmpty())
<div data-place="pd-activity"><div class="pd-two">
    @if($media['requests'] !== null)
    <section class="pd-card" aria-labelledby="pd-req">
        <header class="pd-ch"><h2 id="pd-req">{{ __('Your requests') }}</h2><a class="pd-btn is-flat" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
        @if($media['requests']['mine'])
        <ul class="pd-rows">@foreach($media['requests']['mine'] as $request)<li><span class="pd-grow"><b>{{ $request['title'] }}@if($request['year']) <span class="pd-soft">{{ $request['year'] }}</span>@endif</b><small>{{ $request['text'] }}</small></span>@if($request['stage'])<span class="pd-steps" aria-hidden="true">@for($i = 1; $i <= 3; $i++)<i @class(['is-past' => $i < $request['stage'], 'is-here' => $i === $request['stage']])></i>@endfor</span>@endif</li>@endforeach</ul>
        @else
        <p class="pd-soft">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>
        @endif
        @if($media['requests']['left'])<p class="pd-soft pd-small">{{ implode(', ', $media['requests']['left']) }}</p>@endif
    </section>
    @endif
    @if($month)
    @php($days = $w['days']($media['stats']['days'] ?: []))
    @php($most = max(1, max(array_column($days, 'ms') ?: [1])))
    <section class="pd-card" aria-labelledby="pd-month">
        <header class="pd-ch"><h2 id="pd-month">{{ __('Your last 30 days') }}</h2><a class="pd-link" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a></header>
        <p class="pd-big">{{ $w['time']((int) $month['watch_time_ms']) }}</p><p class="pd-soft">{{ $w['month']($media['stats']) }}</p>
        @if($days)
        <x-scrub class="pd-bars-box" :label="__('Your last 30 days')" :says="array_map(fn ($day) => explode(': ', $day['says'], 2), $days)" :at="count($days) - 1">
            <div class="pd-bars" aria-hidden="true">@foreach($days as $day)<i style="--h: {{ round($day['ms'] / $most, 3) }}" @class(['is-zero' => !$day['ms']])></i>@endforeach<i class="pw-needle"></i></div>
        </x-scrub>
        @endif
        @if($media['stats']['missing'])<x-state kind="partial" />@endif
    </section>
    @endif
</div>
@if($followed->isNotEmpty())
<section class="pd-card pd-follow" aria-labelledby="pd-follow"><header class="pd-ch"><h2 id="pd-follow">{{ __('Series you follow') }}</h2></header>
    <ul>@foreach($followed as $show)<li><b>{{ $show['title'] }}</b><small>{{ __(':seen of :all episodes', ['seen' => min($show['watched'], $show['episodes']), 'all' => $show['episodes']]) }}@if($new = count($media['episodes'][$show['title']] ?? [])), {{ $t(':n new episodes', ['n' => $new]) }}@endif</small><span class="pd-meter" aria-hidden="true"><i style="width: {{ round(100 * min(1, $show['watched'] / $show['episodes'])) }}%"></i></span></li>@endforeach</ul>
</section>
@endif
</div>
@endif
@php($rows = array_filter(['new' => [__('New on your servers'), $shelves['new']], 'coming' => [$t('Coming soon'), $media['coming']], 'popular' => [$t('Popular now'), $shelves['popular']], 'because' => [$t('Because you watched :title', ['title' => $shelves['because']['title']]), $shelves['because']['items']]], fn ($row) => $row[1]))
@if($rows)
<div data-place="pd-titles"><section class="pd-titles" aria-label="{{ $t('On the server') }}" x-data="{ on: '{{ array_key_first($rows) }}' }">
    <div class="pd-seg" role="group" aria-label="{{ $t('On the server') }}">@foreach($rows as $key => [$title])<button type="button" x-on:click="on = '{{ $key }}'" x-bind:aria-pressed="(on === '{{ $key }}').toString()" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $title }}</button>@endforeach</div>
    @foreach($rows as $key => [$title, $items])
    <div x-show="on === '{{ $key }}'" @unless($loop->first) x-cloak @endunless>
        <ul class="pd-films" tabindex="0" aria-label="{{ $title }}">
            @foreach(array_slice($items, 0, 14) as $item)
            @php($url = $item['url'] ?? '')
            <li>@if($url)<a href="{{ $url }}" target="_blank" rel="noopener">@else<div>@endif<x-poster :src="$item['src'] ?? $item['poster'] ?? null" /><b>{{ ($item['show'] ?? '') ?: $item['title'] }}</b><small>{{ isset($item['at']) ? now()->setTimestamp($item['at'])->isoFormat('D MMMM') : ($item['year'] ?? '') }}</small>@if($url)</a>@else</div>@endif</li>
            @endforeach
        </ul>
        @if($key === 'coming' && $media['comingUrl'])<a class="pd-link" href="{{ $media['comingUrl'] }}">{{ $t('See the calendar') }}</a>@endif
        @if($key === 'coming')<x-state :kind="$media['states']['coming']['state'] ?? null" :at="$media['states']['coming']['at'] ?? null" />@endif
    </div>
    @endforeach
    @if(array_sum($media['library']) > 0)<p class="pd-stock">@foreach(['movies' => $t('movies'), 'shows' => __('series'), 'episodes' => $t('episodes'), 'uhd' => __('in 4K')] as $key => $word)@if(($media['library'][$key] ?? 0) > 0)<span><b>{{ Number::format($media['library'][$key]) }}</b> {{ $word }}</span>@endif @endforeach</p>@endif
    @if($media['libraries'])<p class="pd-soft pd-small">{{ __('Your libraries') }}: {{ implode(', ', array_unique(array_column(array_slice($media['libraries'], 0, 12), 'name'))) }}</p>@endif
</section></div>
@endif
@if($plays['state'] === 'old')<x-state kind="old" :at="$plays['at']" />@endif
