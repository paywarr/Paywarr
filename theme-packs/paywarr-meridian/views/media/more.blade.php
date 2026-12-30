{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.media', $media) !!}{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). A part nothing gave is left out. --}}
@php($media += ['playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($w = require base_path('themes/paywarr/data/media-words.php'))
@php($shelves = $media['shelves'] + ['continue' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($month = ($media['stats']['windows']['last_30']['plays'] ?? 0) > 0 ? $media['stats']['windows']['last_30'] : null)
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(4))
@if($media['playing'])
<section class="mr-live mr-panel" aria-labelledby="mr-playing">
    <header class="mr-panel-head"><h2 id="mr-playing">{{ $t('Playing now') }}@if($media['streams'] ?? 0) <small>{{ __(':count of :all streams', ['count' => min(count($media['playing']), $media['streams']), 'all' => $media['streams']]) }}</small>@endif</h2>@if(Route::has('extensions.wizarr.devices'))<a class="mr-text-link" href="{{ route('extensions.wizarr.devices') }}">{{ $t('My devices') }}</a>@endif</header>
    @foreach($media['playing'] as $stream)
    <div class="mr-live-row">
        <x-ring :percent="$stream['percent'] ?? 0"><circle @class(['mr-core', 'is-live' => !$stream['paused']]) cx="26" cy="26" r="4" /></x-ring>
        <p><b>{{ $stream['title'] }}</b>@if($stream['episode']) <span>{{ $stream['episode'] }}</span>@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small></p>
        @include('parts.media.stop')
    </div>
    @endforeach
</section>
@endif
@if($shelves['continue'])
{{-- A title goes into shadow as far as it is seen. --}}
<section class="mr-late" aria-labelledby="mr-started">
    <header class="mr-late-head"><h2 id="mr-started">{{ __('Started, not finished') }}</h2>@if($media['stats'])<a class="mr-text-link" href="{{ $media['stats']['url'] }}">{{ __('Everything you have seen') }}</a>@endif</header>
    <ul class="mr-discs" tabindex="0" aria-labelledby="mr-started">
        @foreach(array_slice($shelves['continue'], 0, 10) as $item)
        @php($one = $w['item']($item))
        <li>@if($item['url'])<a href="{{ $item['url'] }}" target="_blank" rel="noopener">@else<div>@endif<span class="mr-disc" style="--x: {{ $one['percent'] - 100 }}%">@if($src = $item['backdrop'] ?? $item['src'])<img src="{{ $src }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="480px" @endif alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif</span><b>{{ $one['name'] }}</b>@if($one['part'])<small>{{ $one['part'] }}</small>@endif<small>{{ $one['left'] }}</small>@if($one['button'])<span class="sr-only">{{ $one['button'] }}</span>@endif @if($item['url'])</a>@else</div>@endif</li>
        @endforeach
    </ul>
</section>
@elseif(($media['states']['plays']['state'] ?? null) === 'away')
<p class="mr-word"><span class="mr-dot" aria-hidden="true"></span><span>{{ $t('What you have started can\'t all be read right now. Try again shortly.') }}</span></p>
@endif
@if($media['requests'] !== null)
@php($asked = $media['requests']['mine'])
<section class="mr-late" aria-labelledby="mr-req">
    <header class="mr-late-head"><h2 id="mr-req">{{ __('Your requests') }}</h2><a class="mr-text-link" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
    @if($asked)
    @php($names = collect($asked)->pluck('steps')->filter()->sortByDesc(fn ($steps) => count($steps))->values()[0] ?? [])
    @if(count($names) === 6)<p class="mr-over" aria-hidden="true"><span></span>@foreach($names as $step)<span>{{ $step['key'] === 'approved' ? $t('Approved') : $step['name'] }}</span>@endforeach</p>@endif
    <ul class="mr-asked">@foreach($asked as $request)<li><p><b>{{ $request['title'] }}</b>@if($request['year']) <span>{{ $request['year'] }}</span>@endif<em>{{ $request['text'] }}</em></p>@if($request['steps'] ?? [])<x-crossing :steps="$request['steps']" />@endif</li>@endforeach</ul>
    @else
    <p class="mr-soft">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>
    @endif
    @if($media['requests']['left'])<p class="mr-soft">{{ implode(', ', $media['requests']['left']) }}</p>@endif
</section>
@endif
@if($month || $followed->isNotEmpty())
<div class="mr-pair">
    @if($month)
    <section class="mr-panel" aria-labelledby="mr-month">
        <header class="mr-panel-head"><h2 id="mr-month">{{ __('Your last 30 evenings') }}</h2><a class="mr-text-link" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a></header>
        @if($media['stats']['days'])
        @php($days = $w['days']($media['stats']['days']))
        <x-scrub :label="__('Your last 30 evenings')" :says="array_map(fn ($day) => explode(': ', $day['says'], 2), $days)" :at="count($days) - 1" :cols="10" :table="false"><div class="mr-moons" aria-hidden="true">@foreach($days as $i => $day)<x-moon :light="(int) round(100 * min(1, $day['ms'] / 10800000))" x-bind:class="at === {{ $i }} && 'is-read'" />@endforeach</div></x-scrub>
        @endif
        <p class="mr-soft"><b>{{ $w['time']((int) $month['watch_time_ms']) }}</b>, {{ $w['month']($media['stats']) }}. {{ __('A full moon is an evening of three hours.') }}</p>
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
<section class="mr-late mr-picks" aria-label="{{ $t('On the server') }}">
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
