{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). A part nothing gave is left out. --}}
@php($media += ['playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($shelves = $media['shelves'] + ['continue' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($month = $media['stats']['windows']['last_30'] ?? null)
@php($hours = fn (int $ms): string => $ms < 3600000 ? trans_choice(':count minute|:count minutes', intdiv($ms, 60000)) : trans_choice(':count hour|:count hours', (int) round($ms / 3600000)))
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(4))
@if($media['playing'])
<section class="cr-sec" aria-labelledby="cr-playing" data-cr-playing="{{ count($media['playing']) }}">
    <header class="cr-sec-h"><h2 class="cr-h" id="cr-playing">{{ $t('Playing now') }}</h2></header>
    @foreach($media['playing'] as $stream)
    <div class="cr-live cr-well">
        <i class="cr-dot" aria-hidden="true"></i>
        <p><b>{{ $stream['title'] }}</b>@if($stream['episode']) <span class="cr-soft">{{ $stream['episode'] }}</span>@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small></p>
        @if($stream['percent'] !== null)<x-progress-bar :percent="$stream['percent']" />@endif
        @include('parts.media.stop')
    </div>
    @endforeach
</section>
@endif
@if($shelves['continue'])
<section class="cr-sec" aria-labelledby="cr-keep">
    <header class="cr-sec-h"><h2 class="cr-h" id="cr-keep">{{ $t('Continue watching') }}</h2>@if($media['stats'])<a class="cr-link" href="{{ $media['stats']['url'] }}">{{ __('Everything you have seen') }}</a>@endif</header>
    {{-- One is open, as a player; the others wait beside it. Radio fields, so it works without a script. --}}
    <ul class="cr-shelf">
        @foreach(array_slice($shelves['continue'], 0, 6) as $item)
        @php($name = $item['show'] ?? '' ?: $item['title'])
        @php($part = isset($item['season'], $item['episode']) ? sprintf('S%02dE%02d', $item['season'], $item['episode']) : '')
        @php($percent = (int) ($item['percent'] ?? 0))
        <li class="cr-fr">
            <label class="cr-n"><input type="radio" name="cr-shelf" autocomplete="off" @checked($loop->first)><x-poster :src="$item['src']" /><b>{{ $name }}</b><span class="cr-pc">{{ $percent }} %<span class="sr-only"> {{ __('seen') }}</span></span><x-progress-bar :$percent /></label>
            <div class="cr-o">
                <x-poster :src="$item['src']" />
                <div class="cr-in-t">
                    @if($part || $name !== $item['title'])<p class="cr-ep"><b>{{ $part }}</b> {{ $name !== $item['title'] ? $item['title'] : '' }}</p>@endif
                    <h3 @class(['cr-long' => mb_strlen($name) > 22])>{{ $name }}</h3>
                    <div class="cr-player">
                        {{-- "Continue" only where the link opens the title itself; else the server's own start page, and it says so. --}}
                        @if($item['url'])<a class="cr-btn cr-lit" href="{{ $item['url'] }}" target="_blank" rel="noopener"><x-ri-play-fill aria-hidden="true" />{{ $item['direct'] ? __('Continue in :server', ['server' => ucfirst($item['server_type'])]) : __('Open :server', ['server' => ucfirst($item['server_type'])]) }}</a>@endif
                        <x-progress-bar :$percent />
                        <span class="cr-soft">{{ ($item['left'] ?? 0) > 0 ? __(':time left', ['time' => $hours((int) $item['left'])]) : __(':percent % seen', ['percent' => $percent]) }}</span>
                    </div>
                </div>
            </div>
        </li>
        @endforeach
    </ul>
</section>
@endif
@if($month && $month['plays'] > 0 || $followed->isNotEmpty())
<div @class(['cr-sec', 'cr-half' => $month && $month['plays'] > 0 && $followed->isNotEmpty()])>
    @if($month && $month['plays'] > 0)
    <section class="cr-pane cr-mon" aria-labelledby="cr-month">
        <div>
            <h2 class="cr-h" id="cr-month">{{ $t('Your last 30 days') }}</h2>
            <p class="cr-read"><span class="cr-num cr-big">{{ $hours((int) $month['watch_time_ms']) }}</span></p>
            <p class="cr-soft">{{ trans_choice(':count title played|:count titles played', $month['plays']) }}@if(($media['stats']['streak'] ?? 0) > 1), {{ __(':count days in a row', ['count' => $media['stats']['streak']]) }}@endif</p>
            <a class="cr-link" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a>
        </div>
        @if($media['stats']['days'])<x-graph :points="collect($media['stats']['days'])->map(fn ($ms, $day) => [$ms, now()->parse($day)->isoFormat('D MMMM') . ': ' . ($ms ? $hours((int) $ms) : __('nothing played'))])->values()->all()" :from="now()->parse(array_key_first($media['stats']['days']))->isoFormat('D MMMM')" :label="$t('Your last 30 days')" />@endif
    </section>
    @endif
    @if($followed->isNotEmpty())
    <section class="cr-pane" aria-labelledby="cr-follow">
        <h2 class="cr-h" id="cr-follow">{{ __('Series you follow') }}</h2>
        <ul class="cr-eps">@foreach($followed as $show)<li><span class="cr-t">{{ $show['title'] }}@if($new = count($media['episodes'][$show['title']] ?? [])) <em class="cr-df">{{ $t(':n new episodes', ['n' => $new]) }}</em>@endif</span><span class="cr-soft">{{ __(':seen of :all episodes', ['seen' => min($show['watched'], $show['episodes']), 'all' => $show['episodes']]) }}</span>@php($cells = min(24, $show['episodes']))@php($seen = (int) floor(min($show['watched'], $show['episodes']) / $show['episodes'] * $cells))<x-cells :of="$cells" :in="$seen" :now="$seen < $cells ? $seen : null" /></li>@endforeach</ul>
    </section>
    @endif
</div>
@endif
@if($media['requests'] !== null || $media['coming'])
<div @class(['cr-sec', 'cr-half' => $media['requests'] !== null && $media['coming']])>
    @if($media['requests'] !== null)
    <section class="cr-pane" aria-labelledby="cr-req">
        <header class="cr-sec-h"><h2 class="cr-h" id="cr-req">{{ $t('Requests') }}</h2><a class="cr-link" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
        @if($media['requests']['mine'])
        <ul class="cr-req">@foreach($media['requests']['mine'] as $request)<li data-stage="{{ $request['stage'] }}"><span class="cr-t">{{ $request['title'] }}@if($request['year']) <span class="cr-mute">{{ $request['year'] }}</span>@endif</span><span class="cr-s">{{ $request['text'] }}</span><x-way3 :stage="$request['stage']" /></li>@endforeach</ul>
        @else
        <p class="cr-soft">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>
        @endif
        @if($media['requests']['left'])<p class="cr-quota">{{ implode(', ', $media['requests']['left']) }}</p>@endif
    </section>
    @endif
    @if($media['coming'])
    <section class="cr-pane" aria-labelledby="cr-soon">
        <header class="cr-sec-h"><h2 class="cr-h" id="cr-soon">{{ $t('Coming soon') }}</h2>@if($media['comingUrl'])<a class="cr-link" href="{{ $media['comingUrl'] }}">{{ $t('See the calendar') }}</a>@endif</header>
        <ul class="cr-row-p">@foreach(array_slice($media['coming'], 0, 8) as $item)<li><x-poster :src="$item['poster']" /><b>{{ $item['title'] ?? '' }}</b><small>{{ now()->setTimestamp($item['at'])->isoFormat('D MMM') }}</small></li>@endforeach</ul>
    </section>
    @endif
</div>
@endif
@php($rows = array_filter(['new' => [$t('New on the server'), $shelves['new']], 'popular' => [$t('Popular now'), $shelves['popular']], 'because' => [$t('Because you watched :title', ['title' => $shelves['because']['title']]), $shelves['because']['items']]], fn ($row) => $row[1]))
@if($rows)
{{-- One row of posters at a time. Radio fields choose which. --}}
<section class="cr-sec cr-picks" aria-label="{{ $t('On the server') }}">
    @foreach($rows as $key => [$title, $items])
    <label class="cr-pick"><input type="radio" name="cr-picks" autocomplete="off" @checked($loop->first)><span>{{ $title }}</span></label>
    <ul class="cr-row-p" aria-label="{{ $title }}">
        @foreach(array_slice($items, 0, 14) as $item)
        @php($name = $item['show'] ?? '' ?: $item['title'])
        <li>@if($item['url'])<a href="{{ $item['url'] }}" target="_blank" rel="noopener"><x-poster :src="$item['src']" /><b>{{ $name }}</b></a>@else<x-poster :src="$item['src']" /><b>{{ $name }}</b>@endif</li>
        @endforeach
    </ul>
    @endforeach
</section>
@endif
@if(array_sum($media['library']) > 0 || $media['libraries'])
<section class="cr-sec cr-lib cr-well" aria-labelledby="cr-lib">
    <h2 class="cr-h" id="cr-lib">{{ $t('On the server') }}</h2>
    @foreach(['movies' => $t('movies'), 'shows' => __('series'), 'episodes' => $t('episodes'), 'uhd' => __('in 4K')] as $key => $word)
    @if(($media['library'][$key] ?? 0) > 0)<p><span class="cr-num">{{ Number::format($media['library'][$key]) }}</span>{{ $word }}</p>@endif
    @endforeach
    @if($media['libraries'])<ul class="cr-bay" aria-label="{{ $t('Libraries') }}">@foreach(array_slice($media['libraries'], 0, 12) as $library)<li><span>{{ $library['name'] }}</span>@if($library['count'])<b>{{ Number::format($library['count']) }}</b>@endif</li>@endforeach</ul>@endif
</section>
@endif
