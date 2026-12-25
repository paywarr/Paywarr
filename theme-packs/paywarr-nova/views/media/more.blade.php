{{-- What the media servers know, drawn after the page has shown (docs/media-experience.md, mediaMore()). A part nothing gave is left out. --}}
@php($media += ['streams' => 0, 'servers' => [], 'playing' => [], 'shelves' => [], 'episodes' => [], 'requests' => null, 'library' => [], 'libraries' => [], 'coming' => [], 'comingUrl' => null, 'stats' => null])
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($w = require base_path('themes/paywarr/data/media-words.php'))
@php($shelves = $media['shelves'] + ['continue' => [], 'seen' => [], 'because' => ['title' => '', 'items' => []], 'new' => [], 'popular' => []])
@php($month = ($media['stats']['windows']['last_30']['plays'] ?? 0) > 0 ? $media['stats']['windows']['last_30'] : null)
@php($followed = collect($media['stats']['shows'] ?? [])->filter(fn ($show) => ($show['episodes'] ?? 0) > 0)->take(4))
@php($name = fn (array $item) => ($item['show'] ?? '') ?: (string) $item['title'])
@php($plain = fn (array $items) => array_map(fn ($item) => ['src' => $item['src'] ?? $item['poster'] ?? null, 'url' => $item['url'] ?? '', 'name' => $name($item), 'says' => isset($item['at']) ? now()->setTimestamp($item['at'])->isoFormat('D MMMM') : (string) ($item['year'] ?? '')], array_slice($items, 0, 14)))
{{-- A play belongs to the lane with its server's name; when the names differ, to the only server of its type. Else it is on no lane. --}}
@php($laneOf = function (array $item) use ($media) {
    $same = array_values(array_filter($media['servers'], fn ($one) => $one['type'] === ($item['server_type'] ?? '')));
    $named = array_values(array_filter($same, fn ($one) => strcasecmp($one['name'], (string) ($item['server'] ?? '')) === 0));
    $one = $named[0] ?? (count($same) === 1 ? $same[0] : null);

    return $one ? Str::slug($one['type'] . ' ' . $one['name']) : null;
})
@php($dayOf = fn (int $at) => (int) now()->startOfDay()->diffInDays(now()->setTimestamp($at)->startOfDay()))
@php($lanes = collect($shelves['seen'])->filter(fn ($item) => $laneOf($item) && $dayOf($item['at']) >= -7 && $dayOf($item['at']) <= 0)->groupBy($laneOf))
@foreach($lanes as $lane => $items)
<ul class="nv-seen" data-place="nv-sv-{{ $lane }}">
    @foreach($items->groupBy(fn ($item) => $dayOf($item['at'])) as $day => $seen)
    @php($item = $seen[0])
    <li @class(['is-now' => (int) $day === 0]) style="--nv-d: {{ 7 + $day }}">@if($item['url'])<a href="{{ $item['url'] }}" target="_blank" rel="noopener">@else<span>@endif<x-print :src="$item['src']" /><span class="sr-only">{{ now()->addDays((int) $day)->isoFormat('D MMMM') }}: {{ $seen->map($name)->implode(', ') }}</span>@if(count($seen) > 1)<small aria-hidden="true">+{{ count($seen) - 1 }}</small>@endif @if($item['url'])</a>@else</span>@endif</li>
    @endforeach
</ul>
@endforeach
@php($ahead = collect($media['coming'])->filter(fn ($item) => $dayOf($item['at']) >= 0 && $dayOf($item['at']) <= 5)->groupBy(fn ($item) => $dayOf($item['at'])))
@if($ahead->isNotEmpty())
<div class="nv-sv" data-place="nv-ahead">
    <p><b>{{ $t('Coming soon') }}</b>@if($media['comingUrl'])<a class="nv-go" href="{{ $media['comingUrl'] }}">{{ $t('See the calendar') }}</a>@endif</p>
    <div class="nv-tr"><ul class="nv-seen is-ahead">@foreach($ahead as $day => $items)<li style="--nv-d: {{ 7 + $day }}"><span><x-print :src="$items[0]['poster']" /><span class="sr-only">{{ now()->addDays((int) $day)->isoFormat('D MMMM') }}: {{ $items->pluck('title')->implode(', ') }}</span>@if(count($items) > 1)<small aria-hidden="true">+{{ count($items) - 1 }}</small>@endif</span></li>@endforeach</ul></div>
</div>
@endif
@if(($media['stats']['streak'] ?? 0) > 1)<p class="nv-mut" data-place="nv-streak">{{ __(':count days in a row', ['count' => $media['stats']['streak']]) }}</p>@endif
@if($media['playing'] && $media['streams'])<span data-place="nv-streams">{{ __(':count of :all', ['count' => min(count($media['playing']), $media['streams']), 'all' => $media['streams']]) }}</span>@endif
@if($item = $shelves['continue'][0] ?? null)
@php($now = $w['item']($item))
{{-- Without a wide picture the poster stands in, and without that the pane is plain. --}}
<section class="nv-pane nv-stopped" data-place="nv-stopped" aria-labelledby="nv-stopped-h">
    <img src="{{ $item['backdrop'] ?? $item['src'] }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="(max-width: 64rem) 100vw, 760px" @endif alt="" decoding="async" referrerpolicy="no-referrer" data-poster="{{ $item['src'] }}" onerror="this.removeAttribute('srcset'); if (this.dataset.poster) { this.src = this.dataset.poster; this.dataset.poster = '' } else this.remove()">
    <p class="nv-mut">{{ __('Where you stopped') }}</p>
    <h2 id="nv-stopped-h" @class(['is-long' => mb_strlen($now['name']) > 28])>{{ $now['name'] }}</h2>
    @if($now['part'])<p>{{ $now['part'] }}</p>@endif
    <div class="nv-far" style="--nv-p: {{ $now['percent'] }}%" aria-hidden="true"><svg preserveAspectRatio="none" viewBox="0 0 620 40" fill="none"><path d="M0 20C100 0 200 40 320 20S520 6 620 20" /><path d="M0 20C90 36 220 4 330 20S540 34 620 20" /><path d="M0 20C120 12 210 28 320 20S500 26 620 20" /></svg></div>
    <div class="nv-stopped-f"><p>{{ implode(', ', array_filter([$now['left'], $item['server'] ?? ''])) }}</p>@if($now['button'])<a class="nv-btn" href="{{ $item['url'] }}" target="_blank" rel="noopener">{{ $now['button'] }}</a>@endif</div>
</section>
@endif
@if($media['playing'])
<section class="nv-pane" aria-labelledby="nv-live">
    <header><h2 id="nv-live">{{ $t('Playing now') }}</h2></header>
    @foreach($media['playing'] as $stream)
    <div class="nv-live"><p><b>{{ $stream['title'] }}</b>@if($stream['episode']) {{ $stream['episode'] }}@endif<small>{{ implode(', ', array_filter([$stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? __('paused') : ''])) }}</small></p>@include('parts.media.stop')<span class="nv-bar" aria-hidden="true"><i style="width: {{ (int) ($stream['percent'] ?? 0) }}%"></i></span></div>
    @endforeach
</section>
@endif
@if($rest = array_slice($shelves['continue'], 1))
<section class="nv-pane" aria-labelledby="nv-again">
    <header><h2 id="nv-again">{{ __('Pick up again') }}</h2>@if($media['stats'])<a class="nv-go" href="{{ $media['stats']['url'] }}">{{ __('Everything you have seen') }}</a>@endif</header>
    <x-reel-row :label="__('Pick up again')" :items="array_map(fn ($one) => ['src' => $one['src'], 'url' => $one['url'], 'name' => $name($one), 'says' => $w['item']($one)['left']], $rest)" />
</section>
@endif
@php($rows = array_filter(['new' => [__('New on your servers'), $shelves['new']], 'popular' => [$t('Popular now'), $shelves['popular']], 'because' => [$t('Because you watched :title', ['title' => $shelves['because']['title']]), $shelves['because']['items']]], fn ($row) => $row[1]))
@if($rows || $media['requests'] !== null)
<div class="nv-grid">
    @if($rows)
    {{-- One row at a time. Radio fields choose which, so it works without a script. --}}
    <section class="nv-pane nv-picks" aria-label="{{ $t('On the server') }}">
        @foreach($rows as [$title, $items])
        <label class="nv-pick"><input type="radio" name="nv-picks" autocomplete="off" @checked($loop->first)><span>{{ $title }}</span></label>
        <div class="nv-picked"><x-reel-row :label="$title" :items="$plain($items)" /></div>
        @endforeach
    </section>
    @endif
    @if($media['requests'] !== null)
    <section class="nv-pane" aria-labelledby="nv-asked">
        <header><h2 id="nv-asked">{{ __('Your requests') }}</h2><a class="nv-go" href="{{ $media['requests']['url'] }}">{{ __('Ask for a title') }}</a></header>
        @if($media['requests']['mine'])
        <ul class="nv-asked">@foreach($media['requests']['mine'] as $request)<li data-stage="{{ $request['stage'] }}"><b>{{ $request['title'] }}</b> <span>{{ $request['text'] }}</span></li>@endforeach</ul>
        @else<p class="nv-mut">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>@endif
        @if($media['requests']['left'])<p class="nv-mut nv-left">{{ implode(', ', $media['requests']['left']) }}</p>@endif
    </section>
    @endif
</div>
@endif
@if($month || $followed->isNotEmpty())
<div class="nv-grid nv-even">
    @if($month)
    @php($days = $w['days']($media['stats']['days'] ?? []))
    @php($most = max([1, ...array_column($days, 'ms')]))
    <section class="nv-pane nv-month" aria-labelledby="nv-month">
        <header><h2 id="nv-month">{{ __('Your last 30 days') }}</h2><a class="nv-go" href="{{ $media['stats']['url'] }}">{{ $t('My stats') }}</a></header>
        <p class="nv-figure"><b>{{ $w['time']((int) $month['watch_time_ms']) }}</b> {{ $w['month']($media['stats']) }}</p>
        @if($days)<ol class="nv-tide">@foreach($days as $day)<li style="--nv-h: {{ round(100 * $day['ms'] / $most) }}%" title="{{ $day['says'] }}"><span class="sr-only">{{ $day['says'] }}</span></li>@endforeach</ol>@endif
    </section>
    @endif
    @if($followed->isNotEmpty())
    <section class="nv-pane" aria-labelledby="nv-follow">
        <header><h2 id="nv-follow">{{ __('Series you follow') }}</h2></header>
        <ul class="nv-do nv-follow">@foreach($followed as $show)<li><p>{{ $show['title'] }}@if($new = count($media['episodes'][$show['title']] ?? [])) <em>{{ $t(':n new episodes', ['n' => $new]) }}</em>@endif</p><small>{{ __(':seen of :all episodes', ['seen' => min($show['watched'], $show['episodes']), 'all' => $show['episodes']]) }}</small><span class="nv-bar" aria-hidden="true"><i style="width: {{ (int) round(100 * min(1, $show['watched'] / $show['episodes'])) }}%"></i></span></li>@endforeach</ul>
    </section>
    @endif
</div>
@endif
@if(array_sum($media['library']) > 0 || $media['libraries'])
<section class="nv-stock" aria-label="{{ $t('Libraries') }}">
    @foreach(['movies' => $t('movies'), 'shows' => __('series'), 'episodes' => $t('episodes'), 'uhd' => __('in 4K')] as $key => $word)
    @if(($media['library'][$key] ?? 0) > 0)<p><b>{{ Number::format($media['library'][$key]) }}</b> {{ $word }}</p>@endif
    @endforeach
    @if($media['libraries'])<p class="nv-mut">{{ implode(', ', array_column(array_slice($media['libraries'], 0, 12), 'name')) }}</p>@endif
</section>
@endif
