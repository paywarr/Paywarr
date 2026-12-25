{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). A part nothing gave is left out.
     What is started on a server goes on that server's plate in the desk; the knob turns to the next title, with radio fields, so it works without a script. --}}
@php($media += ['streams' => 0, 'servers' => [], 'playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($w = require base_path('themes/paywarr/data/media-words.php'))
@php($shelves = $media['shelves'] + ['continue' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($month = ($media['stats']['windows']['last_30']['plays'] ?? 0) > 0 ? $media['stats']['windows']['last_30'] : null)
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(4))
@php($name = fn (array $item) => ($item['show'] ?? '') ?: (string) $item['title'])
@php($top = $shelves['continue'][0]['server'] ?? '')
@foreach(collect($shelves['continue'])->filter(fn ($item) => ($item['server'] ?? '') !== '')->groupBy('server') as $server => $items)
@php($key = substr(md5($server), 0, 8))
@php($items = $items->take(8)->values())
<div class="jd-films" data-place="jd-on-{{ $key }}" @if($server === $top) data-jd-first @endif>
    @foreach($items as $at => $item)
    @php($now = $w['item']($item))
    @php($part = min(99, max(0, (int) $now['percent'])) / 100)
    <input type="radio" name="jd-film-{{ $key }}" id="jd-film-{{ $key }}-{{ $at }}" autocomplete="off" aria-label="{{ $now['name'] }}" @checked($at === 0)>
    <article class="jd-film" style="--jd-p: {{ (int) $now['percent'] }}%">
        <x-case :src="$item['src']" />
        <div class="jd-screen">
            {{-- Without a wide picture the screen is dark, with the title on it. --}}
            @if($item['backdrop'] ?? null)<img src="{{ $item['backdrop'] }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="(max-width: 860px) 100vw, 760px" @endif alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.remove()">@endif
            <div><h2 @class(['is-long' => mb_strlen($now['name']) > 22])>{{ $now['name'] }}</h2>@if($now['part'])<p>{{ $now['part'] }}</p>@endif<p>{{ $now['left'] }}</p></div>
        </div>
        <p class="jd-scale" aria-hidden="true"><span>{{ $item['left'] ? $w['time']((int) round($item['left'] * $part / (1 - $part))) : '' }}</span><span>{{ $item['left'] ? $w['time']((int) round($item['left'] / (1 - $part))) : '' }}</span></p>
        <div class="jd-hands">
            @if($now['button'])<a class="jd-btn" href="{{ $item['url'] }}" target="_blank" rel="noopener">{{ $now['button'] }}</a>@endif
            @if(count($items) > 1)<label for="jd-film-{{ $key }}-{{ ($at + 1) % count($items) }}"><span>{{ __(':at of :all started', ['at' => $at + 1, 'all' => count($items)]) }}</span><i class="jd-knob" style="--jd-at: {{ round($at / (count($items) - 1) * 260 - 130) }}deg" aria-hidden="true"></i></label>@endif
        </div>
    </article>
    @endforeach
</div>
@endforeach
@if($rest = array_slice($shelves['continue'], 1))
<section aria-labelledby="jd-rest">
    <header class="jd-top"><h2 id="jd-rest">{{ __('Started') }}</h2>@if($media['stats'])<a class="jd-link" href="{{ $media['stats']['url'] }}">{{ __('Everything you have seen') }}</a>@endif</header>
    <ul class="jd-shelf jd-well" tabindex="0" aria-labelledby="jd-rest">@foreach($rest as $item)@php($one = $w['item']($item))<li>@if($item['url'])<a href="{{ $item['url'] }}" target="_blank" rel="noopener">@else<div>@endif<x-case :src="$item['src']" :percent="$one['percent']" /><b>{{ $one['name'] }}</b><small>{{ $one['left'] }}</small>@if($item['url'])</a>@else</div>@endif</li>@endforeach</ul>
</section>
@endif
@if($month || $media['playing'] || $media['requests'] !== null)
<div class="jd-dash">
    @if($month)
    @php($days = count(array_filter(array_slice($media['stats']['days'] ?? [], -30, null, true))))
    <section class="jd-plate jd-pad" aria-labelledby="jd-hours">
        <header class="jd-top"><h2 id="jd-hours">{{ __('The last 30 days') }}</h2><a class="jd-link" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a></header>
        <x-arch :big="$w['time']((int) $month['watch_time_ms'])" :say="$days ? __('on :days of 30 days', ['days' => $days]) : ''" :part="$days / 30" />
        <p class="jd-mut">{{ Str::ucfirst($w['month']($media['stats'])) }}</p>
    </section>
    @endif
    @if($media['playing'])
    <section class="jd-plate jd-pad" aria-labelledby="jd-now">
        <header class="jd-top"><h2 id="jd-now">{{ $t('Playing now') }}</h2>@if(Route::has('extensions.wizarr.devices'))<a class="jd-link" href="{{ route('extensions.wizarr.devices') }}">{{ $t('My devices') }}</a>@endif</header>
        @if($media['streams'])<x-arch :big="__(':count of :all', ['count' => min(count($media['playing']), $media['streams']), 'all' => $media['streams']])" :say="__('streams in use')" :part="count($media['playing']) / $media['streams']" />@endif
        @foreach($media['playing'] as $stream)
        <div class="jd-play"><p><b>{{ $stream['title'] }}</b>@if($stream['episode']) {{ $stream['episode'] }}@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small></p>@include('parts.media.stop')<span class="jd-track" style="--jd-p: {{ (int) ($stream['percent'] ?? 0) }}%" aria-hidden="true"></span></div>
        @endforeach
    </section>
    @endif
    @if($media['requests'] !== null)
    <section class="jd-plate jd-pad" aria-labelledby="jd-asked">
        <header class="jd-top"><h2 id="jd-asked">{{ __('Your requests') }}</h2><a class="jd-link" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
        @if($media['requests']['mine'])
        <ul class="jd-asks">@foreach($media['requests']['mine'] as $request)<li><p>{{ $request['title'] }}@if($request['year']) <small>{{ $request['year'] }}</small>@endif<small>{{ $request['text'] }}</small></p><span class="jd-bolts" aria-hidden="true">@for($i = 1; $i <= 3; $i++)<i @class(['is-in' => $i <= $request['stage']])></i>@endfor</span></li>@endforeach</ul>
        @else<p class="jd-mut">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>@endif
        @if($media['requests']['left'])<p class="jd-mut">{{ implode(', ', $media['requests']['left']) }}</p>@endif
    </section>
    @endif
</div>
@endif
@php($rows = array_filter(['new' => [__('New on your servers'), $shelves['new']], 'popular' => [$t('Popular now'), $shelves['popular']], 'because' => [$t('Because you watched :title', ['title' => $shelves['because']['title']]), $shelves['because']['items']], 'coming' => [$t('Coming soon'), $media['coming']]], fn ($row) => $row[1]))
@if($rows)
{{-- One rack at a time. Radio fields choose which, so it works without a script. --}}
<section class="jd-racks" aria-label="{{ $t('On the server') }}">
    @foreach($rows as $key => [$title, $items])
    <label class="jd-tab"><input type="radio" name="jd-racks" autocomplete="off" @checked($loop->first)><span>{{ $title }}</span></label>
    <div class="jd-tabbed">
        <ul class="jd-shelf jd-well" tabindex="0" aria-label="{{ $title }}">@foreach(array_slice($items, 0, 14) as $item)@php($url = $item['url'] ?? '')<li>@if($url)<a href="{{ $url }}" target="_blank" rel="noopener">@else<div>@endif<x-case :src="$item['src'] ?? $item['poster'] ?? null" /><b>{{ $name($item) }}</b><small>{{ isset($item['at']) ? now()->setTimestamp($item['at'])->isoFormat('D MMMM') : (($item['server'] ?? '') ?: ($item['year'] ?? '')) }}</small>@if($url)</a>@else</div>@endif</li>@endforeach</ul>
        @if($key === 'coming' && $media['comingUrl'])<a class="jd-link" href="{{ $media['comingUrl'] }}">{{ $t('See the calendar') }}</a>@endif
    </div>
    @endforeach
</section>
@endif
@if($followed->isNotEmpty())
<section class="jd-plate jd-pad" aria-labelledby="jd-follow">
    <header class="jd-top"><h2 id="jd-follow">{{ __('Series you follow') }}</h2></header>
    <ul class="jd-follow">@foreach($followed as $show)<li><p>{{ $show['title'] }}@if($new = count($media['episodes'][$show['title']] ?? [])) <em>{{ $t(':n new episodes', ['n' => $new]) }}</em>@endif</p><small>{{ __(':seen of :all episodes', ['seen' => min($show['watched'], $show['episodes']), 'all' => $show['episodes']]) }}</small><span class="jd-track" style="--jd-p: {{ (int) round(100 * min(1, $show['watched'] / $show['episodes'])) }}%" aria-hidden="true"></span></li>@endforeach</ul>
</section>
@endif
@if(array_sum($media['library']) > 0 || $media['libraries'])
<section class="jd-stock" aria-label="{{ $t('Libraries') }}">
    @foreach(['movies' => $t('movies'), 'shows' => __('series'), 'episodes' => $t('episodes'), 'uhd' => __('in 4K')] as $key => $word)
    @if(($media['library'][$key] ?? 0) > 0)<p><b>{{ Number::format($media['library'][$key]) }}</b> {{ $word }}</p>@endif
    @endforeach
    @if($media['libraries'])<p class="jd-mut">{{ implode(', ', array_column(array_slice($media['libraries'], 0, 12), 'name')) }}</p>@endif
</section>
@endif
