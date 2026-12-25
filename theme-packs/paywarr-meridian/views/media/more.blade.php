{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). A part nothing gave is left out. --}}
@php($media += ['playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($w = require base_path('themes/paywarr/data/media-words.php'))
@php($shelves = $media['shelves'] + ['continue' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($month = ($media['stats']['windows']['last_30']['plays'] ?? 0) > 0 ? $media['stats']['windows']['last_30'] : null)
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(4))
@php($rest = array_slice($shelves['continue'], 1))
@if($item = $shelves['continue'][0] ?? null)
@php($now = $w['item']($item))
<div class="mr-now" data-place="mr-now">
    <h2 @class(['is-long' => mb_strlen($now['name']) > 16, 'is-longer' => mb_strlen($now['name']) > 34])>{{ $now['name'] }}</h2>
    <p>{{ implode(', ', array_filter([$now['part'], $item['server'] ?? '', __(':percent % seen', ['percent' => $now['percent']])])) }}</p>
    <div class="mr-now-ways">
        @if($now['button'])<a class="mr-button" href="{{ $item['url'] }}" target="_blank" rel="noopener">{{ $now['button'] }}</a>@endif
        @if($rest)<a class="mr-button is-ghost" href="#mr-started">{{ __('All you have started') }}</a>@endif
    </div>
</div>
{{-- The picture is eclipsed as far as it is seen. Without a wide picture the poster stands in, and without that a plain disc. --}}
<div class="mr-disc" data-place="mr-disc" style="--x: -{{ 100 - $now['percent'] }}%">
    <div class="mr-disc-face" aria-hidden="true">
        <img src="{{ $item['backdrop'] ?? $item['src'] }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="(max-width: 60rem) 560px, 720px" @endif alt="" decoding="async" referrerpolicy="no-referrer" data-poster="{{ $item['src'] }}" onerror="this.removeAttribute('srcset'); if (this.dataset.poster) { this.src = this.dataset.poster; this.dataset.poster = '' } else this.remove()">
        <i></i>
    </div>
    <svg viewBox="0 0 100 100" fill="none" aria-hidden="true"><circle cx="50" cy="50" r="48.6" /><circle cx="50" cy="50" r="48.6" pathLength="100" stroke-dasharray="{{ $now['percent'] }} 100" /></svg>
    <p><b>{{ ($item['left'] ?? 0) > 0 ? max(1, intdiv((int) $item['left'], 60000)) : $now['percent'] . ' %' }}</b><span>{{ ($item['left'] ?? 0) > 0 ? __('min left') : __('seen') }}</span></p>
</div>
@endif
@if($media['playing'] && ($media['streams'] ?? 0))
@php($count = min(count($media['playing']), $media['streams']))
<div class="mr-orbit" data-place="mr-streams">
    <x-ring :percent="100 * $count / $media['streams']" />
    <p><b>{{ __(':count of :all streams', ['count' => $count, 'all' => $media['streams']]) }}</b><span>{{ implode(', ', array_filter(array_column($media['playing'], 'device'))) }}</span>@if(Route::has('extensions.wizarr.devices'))<a class="mr-text-link" href="{{ route('extensions.wizarr.devices') }}">{{ $t('My devices') }}</a>@endif</p>
</div>
@endif
@if($media['playing'])
<section class="mr-live mr-panel" aria-labelledby="mr-playing">
    <header class="mr-panel-head"><h2 id="mr-playing">{{ $t('Playing now') }}</h2></header>
    @foreach($media['playing'] as $stream)
    <div class="mr-live-row">
        <x-ring :percent="$stream['percent'] ?? 0"><circle @class(['mr-core', 'is-live' => !$stream['paused']]) cx="26" cy="26" r="4" /></x-ring>
        <p><b>{{ $stream['title'] }}</b>@if($stream['episode']) <span>{{ $stream['episode'] }}</span>@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small></p>
        @include('parts.media.stop')
    </div>
    @endforeach
</section>
@endif
@if($rest)
<section class="mr-shelf" id="mr-started" aria-labelledby="mr-started-h">
    <header class="mr-shelf-head"><h2 id="mr-started-h">{{ __('Started, not finished') }}</h2>@if($media['stats'])<a class="mr-text-link" href="{{ $media['stats']['url'] }}">{{ __('Everything you have seen') }}</a>@endif</header>
    <ul class="mr-prints" tabindex="0" aria-labelledby="mr-started-h">
        @foreach($rest as $item)
        @php($one = $w['item']($item))
        <li>@if($item['url'])<a href="{{ $item['url'] }}" target="_blank" rel="noopener">@else<div>@endif<x-print :src="$item['src']" /><span class="mr-print-t"><x-moon :light="100 - $one['percent']" /><span><b>{{ $one['name'] }}</b><small>{{ $one['left'] }}</small></span></span>@if($item['url'])</a>@else</div>@endif</li>
        @endforeach
    </ul>
</section>
@endif
@if($month || $media['requests'] !== null || $followed->isNotEmpty())
<div class="mr-pair">
    @if($month)
    <section class="mr-panel" aria-labelledby="mr-month">
        <header class="mr-panel-head"><h2 id="mr-month">{{ __('Your last 30 evenings') }}</h2><a class="mr-text-link" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a></header>
        @if($media['stats']['days'])
        <div class="mr-moons">@foreach($w['days']($media['stats']['days']) as $day)<x-moon :light="(int) round(100 * min(1, $day['ms'] / 10800000))" :says="$day['says']" />@endforeach</div>
        @endif
        <p class="mr-soft"><b>{{ $w['time']((int) $month['watch_time_ms']) }}</b>, {{ $w['month']($media['stats']) }}. {{ __('A full moon is an evening of three hours.') }}</p>
    </section>
    @endif
    @if($media['requests'] !== null)
    <section class="mr-panel" aria-labelledby="mr-req">
        <header class="mr-panel-head"><h2 id="mr-req">{{ __('Your requests') }}</h2><a class="mr-text-link" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
        @if($media['requests']['mine'])
        <ul class="mr-way">@foreach($media['requests']['mine'] as $request)<li><p><b>{{ $request['title'] }}</b>@if($request['year']) <span>{{ $request['year'] }}</span>@endif<em>{{ $request['text'] }}</em></p>@if($request['stage'])<i aria-hidden="true">@for($i = 1; $i <= 3; $i++)<u @class(['is-here' => $i === $request['stage'], 'is-past' => $i < $request['stage']])></u>@endfor</i>@endif</li>@endforeach</ul>
        @else
        <p class="mr-soft">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>
        @endif
        @if($media['requests']['left'])<p class="mr-soft">{{ implode(', ', $media['requests']['left']) }}</p>@endif
    </section>
    @endif
    @if($followed->isNotEmpty())
    <section class="mr-panel" aria-labelledby="mr-follow">
        <header class="mr-panel-head"><h2 id="mr-follow">{{ __('Series you follow') }}</h2></header>
        <ul class="mr-do">@foreach($followed as $show)<li><x-moon :light="(int) round(100 * min(1, $show['watched'] / $show['episodes']))" /><span>{{ $show['title'] }}@if($new = count($media['episodes'][$show['title']] ?? [])) <em>{{ $t(':n new episodes', ['n' => $new]) }}</em>@endif<small>{{ __(':seen of :all episodes', ['seen' => min($show['watched'], $show['episodes']), 'all' => $show['episodes']]) }}</small></span></li>@endforeach</ul>
    </section>
    @endif
</div>
@endif
@php($rows = array_filter(['new' => [__('New on your servers'), $shelves['new']], 'popular' => [$t('Popular now'), $shelves['popular']], 'because' => [$t('Because you watched :title', ['title' => $shelves['because']['title']]), $shelves['because']['items']], 'coming' => [$t('Coming soon'), $media['coming']]], fn ($row) => $row[1]))
@if($rows)
{{-- One row of posters at a time. Radio fields choose which, so it works without a script. --}}
<section class="mr-shelf mr-picks" aria-label="{{ $t('On the server') }}">
    @foreach($rows as $key => [$title, $items])
    <label class="mr-pick"><input type="radio" name="mr-picks" autocomplete="off" @checked($loop->first)><span>{{ $title }}</span></label>
    <div class="mr-picked">
        <ul class="mr-prints" tabindex="0" aria-label="{{ $title }}">
            @foreach(array_slice($items, 0, 14) as $item)
            @php($url = $item['url'] ?? '')
            <li>@if($url)<a href="{{ $url }}" target="_blank" rel="noopener">@else<div>@endif<x-print :src="$item['src'] ?? $item['poster'] ?? null" /><span class="mr-print-t"><span><b>{{ $item['show'] ?? '' ?: $item['title'] }}</b><small>{{ isset($item['at']) ? now()->setTimestamp($item['at'])->isoFormat('D MMMM') : ($item['year'] ?? '') }}</small></span></span>@if($url)</a>@else</div>@endif</li>
            @endforeach
        </ul>
        @if($key === 'coming' && $media['comingUrl'])<a class="mr-text-link" href="{{ $media['comingUrl'] }}">{{ $t('See the calendar') }}</a>@endif
    </div>
    @endforeach
</section>
@endif
@if(array_sum($media['library']) > 0 || $media['libraries'])
<section class="mr-stock" aria-label="{{ $t('Libraries') }}">
    @foreach(['movies' => $t('movies'), 'shows' => __('series'), 'episodes' => $t('episodes'), 'uhd' => __('in 4K')] as $key => $word)
    @if(($media['library'][$key] ?? 0) > 0)<p><b>{{ Number::format($media['library'][$key]) }}</b> {{ $word }}</p>@endif
    @endforeach
    @if($media['libraries'])<p class="mr-soft">{{ implode(', ', array_column(array_slice($media['libraries'], 0, 12), 'name')) }}</p>@endif
</section>
@endif
