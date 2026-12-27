{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.media', $media) !!}{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). A part nothing gave is left out.
     Heat is time spent: an evening glows as much as was watched. --}}
@php($media += ['streams' => 0, 'playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($w = require base_path('themes/paywarr/data/media-words.php'))
@php($shelves = $media['shelves'] + ['continue' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($month = ($media['stats']['windows']['last_30']['plays'] ?? 0) > 0 ? $media['stats']['windows']['last_30'] : null)
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(4))
@php($name = fn (array $item) => ($item['show'] ?? '') ?: (string) $item['title'])
@if($shelves['continue'])
<section data-place="em-tix" aria-labelledby="em-tix-h">
    <header class="em-over"><h2 id="em-tix-h">{{ __('Where you stopped') }}</h2>@if($media['stats'])<a class="em-go" href="{{ $media['stats']['url'] }}">{{ __('Everything you have seen') }}</a>@endif</header>
    <div class="em-tix">@foreach(array_slice($shelves['continue'], 0, 4) as $item)<x-ticket :$item :now="$w['item']($item)" />@endforeach</div>
</section>
@elseif(($media['states']['plays']['state'] ?? null) === 'away')
<p class="em-card em-word" data-place="em-tix">{{ $t('What you have started can\'t all be read right now. Try again shortly.') }}</p>
@endif
@if($media['playing'])
<section class="em-card em-live" aria-labelledby="em-live-h">
    <header><h2 id="em-live-h">{{ $t('Playing now') }}</h2>@if($media['streams'])<span class="em-mut">{{ __(':count of :all streams', ['count' => min(count($media['playing']), $media['streams']), 'all' => $media['streams']]) }}</span>@endif</header>
    @foreach($media['playing'] as $stream)
    <div class="em-live-r"><p><b>{{ $stream['title'] }}</b>@if($stream['episode']) {{ $stream['episode'] }}@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small></p>@include('parts.media.stop')<span class="em-heat-line" aria-hidden="true"><i style="width: {{ (int) ($stream['percent'] ?? 0) }}%"></i></span></div>
    @endforeach
    @if(Route::has('extensions.wizarr.devices'))<a class="em-go" href="{{ route('extensions.wizarr.devices') }}">{{ $t('My devices') }}</a>@endif
</section>
@endif
@php($days = $month ? array_slice($w['days']($media['stats']['days'] ?? []), -28) : [])
@if($media['requests'] !== null || $month)
<div class="em-duo">
    @if($media['requests'] !== null)
    <section aria-labelledby="em-asked-h">
        <header class="em-over"><h2 id="em-asked-h">{{ __('Your requests') }}</h2><a class="em-go" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
        @if($media['requests']['mine'])
        <ul class="em-asks">@foreach($media['requests']['mine'] as $request)<li><p><b>{{ $request['title'] }}</b>@if($request['year']) {{ $request['year'] }}@endif<small>{{ $request['text'] }}</small></p>@if($request['steps'] ?? [])<x-stamps :steps="$request['steps']" />@endif</li>@endforeach</ul>
        @else<p class="em-mut">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>@endif
        @if($media['requests']['left'])<p class="em-mut">{{ implode(', ', $media['requests']['left']) }}</p>@endif
    </section>
    @endif
    @if($month)
    <section aria-labelledby="em-weeks">
        <header class="em-over"><h2 id="em-weeks">{{ __('Four weeks') }}</h2><a class="em-go" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a></header>
        @if($days)
        {{-- A coal for each evening, white-hot at three hours. --}}
        <x-scrub :label="__('Four weeks')" :says="array_map(fn ($day) => explode(': ', $day['says'], 2), $days)" :at="count($days) - 1" :cols="7" :table="false"><span class="em-coals" aria-hidden="true">@foreach($days as $i => $day)<i style="--em-h: {{ round(min(1, $day['ms'] / 10800000), 2) }}" x-bind:class="at === {{ $i }} && 'is-read'"></i>@endforeach</span></x-scrub>
        @endif
        <p class="em-mut">{{ __(':time the last 30 days', ['time' => $w['time']((int) $month['watch_time_ms'])]) }}, {{ $w['month']($media['stats']) }}.</p>
    </section>
    @endif
</div>
@endif
@php($rows = array_filter(['new' => [__('New on your servers'), $shelves['new']], 'popular' => [$t('Popular now'), $shelves['popular']], 'because' => [$t('Because you watched :title', ['title' => $shelves['because']['title']]), $shelves['because']['items']], 'coming' => [$t('Coming soon'), $media['coming']]], fn ($row) => $row[1]))
@if($rows)
{{-- One shelf at a time. Radio fields choose which, so it works without a script. --}}
<section class="em-card em-racks" aria-label="{{ $t('On the server') }}">
    @foreach($rows as $key => [$title, $items])
    <label class="em-tab"><input type="radio" name="em-shelves" autocomplete="off" @checked($loop->first)><span>{{ $title }}</span></label>
    <div class="em-tabbed">
        <ul class="em-reel" tabindex="0" aria-label="{{ $title }}">@foreach(array_slice($items, 0, 14) as $item)@php($url = $item['url'] ?? '')<li>@if($url)<a href="{{ $url }}" target="_blank" rel="noopener">@else<div>@endif<x-warm :src="$item['src'] ?? $item['poster'] ?? null" /><b>{{ $name($item) }}</b><small>{{ isset($item['at']) ? now()->setTimestamp($item['at'])->isoFormat('D MMMM') : ($item['year'] ?? '') }}</small>@if($url)</a>@else</div>@endif</li>@endforeach</ul>
        @if($key === 'coming' && $media['comingUrl'])<a class="em-go" href="{{ $media['comingUrl'] }}">{{ $t('See the calendar') }}</a>@endif
    </div>
    @endforeach
</section>
@endif
@if($followed->isNotEmpty())
<section class="em-card" aria-labelledby="em-follow">
    <header><h2 id="em-follow">{{ __('Series you follow') }}</h2></header>
    <ul class="em-follow">@foreach($followed as $show)<li><p>{{ $show['title'] }}@if($new = count($media['episodes'][$show['title']] ?? [])) <em>{{ $t(':n new episodes', ['n' => $new]) }}</em>@endif</p><small>{{ __(':seen of :all episodes', ['seen' => min($show['watched'], $show['episodes']), 'all' => $show['episodes']]) }}</small><span class="em-heat-line" aria-hidden="true"><i style="width: {{ (int) round(100 * min(1, $show['watched'] / $show['episodes'])) }}%"></i></span></li>@endforeach</ul>
</section>
@endif
@if(array_sum($media['library']) > 0 || $media['libraries'])
<section class="em-stock" aria-label="{{ $t('Libraries') }}">
    @foreach(['movies' => $t('movies'), 'shows' => __('series'), 'episodes' => $t('episodes'), 'uhd' => __('in 4K')] as $key => $word)
    @if(($media['library'][$key] ?? 0) > 0)<p><b>{{ Number::format($media['library'][$key]) }}</b> {{ $word }}</p>@endif
    @endforeach
    @if($media['libraries'])<p class="em-mut">{{ implode(', ', array_column(array_slice($media['libraries'], 0, 12), 'name')) }}</p>@endif
</section>
@endif
