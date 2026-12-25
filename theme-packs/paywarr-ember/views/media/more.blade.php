{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). A part nothing gave is left out.
     Heat is time spent: a poster glows as far as it is seen, a weekday as much as was watched. --}}
@php($media += ['streams' => 0, 'playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($w = require base_path('themes/paywarr/data/media-words.php'))
@php($shelves = $media['shelves'] + ['continue' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($month = ($media['stats']['windows']['last_30']['plays'] ?? 0) > 0 ? $media['stats']['windows']['last_30'] : null)
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(4))
@php($name = fn (array $item) => ($item['show'] ?? '') ?: (string) $item['title'])
@if($item = $shelves['continue'][0] ?? null)
@php($now = $w['item']($item))
{{-- Without a wide picture the light alone is behind the poster. --}}
<section class="em-card em-hot" data-place="em-hot" aria-labelledby="em-hot-h">
    @if($item['backdrop'] ?? null)<img class="em-hot-p" src="{{ $item['backdrop'] }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="(max-width: 64rem) 100vw, 930px" @endif alt="" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif
    <x-warm :src="$item['src']" :percent="$now['percent']" />
    <div><h2 id="em-hot-h" @class(['is-long' => mb_strlen($now['name']) > 24])>{{ $now['name'] }}</h2>@if($now['part'])<p>{{ $now['part'] }}</p>@endif<p>{{ implode(', ', array_filter([$now['left'], $item['server'] ?? ''])) }}</p></div>
    @if($now['button'])<a class="em-btn" href="{{ $item['url'] }}" target="_blank" rel="noopener">{{ $now['button'] }}</a>@endif
</section>
@endif
@if($media['playing'])
<section class="em-card em-live" data-place="em-live" aria-labelledby="em-live-h">
    <header><h2 id="em-live-h">{{ $t('Playing now') }}</h2>@if($media['streams'])<span class="em-mut">{{ __(':count of :all streams', ['count' => min(count($media['playing']), $media['streams']), 'all' => $media['streams']]) }}</span>@endif</header>
    @foreach($media['playing'] as $stream)
    <div class="em-live-r"><p><b>{{ $stream['title'] }}</b>@if($stream['episode']) {{ $stream['episode'] }}@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small></p>@include('parts.media.stop')<span class="em-heat-line" aria-hidden="true"><i style="width: {{ (int) ($stream['percent'] ?? 0) }}%"></i></span></div>
    @endforeach
    @if(Route::has('extensions.wizarr.devices'))<a class="em-go" href="{{ route('extensions.wizarr.devices') }}">{{ $t('My devices') }}</a>@endif
</section>
@endif
@if($month)
@php($week = array_fill(1, 7, 0))
@foreach(array_slice($media['stats']['days'] ?? [], -28, null, true) as $day => $ms)@php($week[now()->parse($day)->isoWeekday()] += (int) $ms)@endforeach
@php($most = max($week))
<section class="em-card" data-place="em-week" aria-labelledby="em-week-h">
    <header><h2 id="em-week-h">{{ __('Your week') }}</h2><a class="em-go" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a></header>
    @if($most)
    <ol class="em-heat">@foreach($week as $day => $ms)@php($at = now()->startOfWeek(1)->addDays($day - 1))@php($heat = (int) round(100 * $ms / $most))<li style="--em-h: {{ $heat }}%"><span aria-hidden="true">{{ Str::ucfirst($at->isoFormat('dd')) }}</span><span class="sr-only">{{ $at->isoFormat('dddd') }}: {{ $ms ? $w['time']((int) round($ms / 4)) : __('nothing played') }}</span></li>@endforeach</ol>
    @endif
    <p class="em-mut">{{ __(':time the last 30 days', ['time' => $w['time']((int) $month['watch_time_ms'])]) }}, {{ $w['month']($media['stats']) }}.@if($most) {{ __('Warmest: :day.', ['day' => now()->startOfWeek(1)->addDays(array_search($most, $week, true) - 1)->isoFormat('dddd')]) }}@endif</p>
</section>
@endif
@if($media['requests'] !== null)
<section class="em-card" data-place="em-asked" aria-labelledby="em-asked-h">
    <header><h2 id="em-asked-h">{{ __('Your requests') }}</h2><a class="em-go" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
    @if($media['requests']['mine'])
    <ul class="em-asks">@foreach($media['requests']['mine'] as $request)<li><p>{{ $request['title'] }}@if($request['year']) <small>{{ $request['year'] }}</small>@endif</p><i data-stage="{{ $request['stage'] }}">{{ $request['text'] }}</i></li>@endforeach</ul>
    @else<p class="em-mut">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>@endif
    @if($media['requests']['left'])<p class="em-mut">{{ implode(', ', $media['requests']['left']) }}</p>@endif
</section>
@endif
@if($rest = array_slice($shelves['continue'], 1))
<section class="em-card" aria-labelledby="em-still">
    <header><h2 id="em-still">{{ __('Still warm') }}</h2>@if($media['stats'])<a class="em-go" href="{{ $media['stats']['url'] }}">{{ __('Everything you have seen') }}</a>@endif</header>
    <ul class="em-reel" tabindex="0" aria-labelledby="em-still">@foreach($rest as $item)@php($one = $w['item']($item))<li>@if($item['url'])<a href="{{ $item['url'] }}" target="_blank" rel="noopener">@else<div>@endif<x-warm :src="$item['src']" :percent="$one['percent']" /><b>{{ $one['name'] }}</b><small>{{ $one['left'] }}</small>@if($item['url'])</a>@else</div>@endif</li>@endforeach</ul>
</section>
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
