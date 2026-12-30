{{-- The parts of Watch that ask the media servers. $media: mediaMore() (docs/media-experience.md). A part nobody gives is not there, and one that did not answer says so. --}}
@php
    $media += ['playing' => [], 'shelves' => [], 'requests' => null, 'coming' => [], 'comingUrl' => null, 'states' => [], 'streams' => 0];
    $shelves = $media['shelves'] + ['continue' => [], 'next' => [], 'new' => [], 'popular' => []];
    $state = fn (string $part) => $media['states'][$part]['state'] ?? null;
    $since = fn (string $part) => ($at = $media['states'][$part]['at'] ?? null) ? now()->setTimestamp((int) $at)->diffForHumans() : '';
    $name = fn (array $item) => ($item['show'] ?? '') ?: (string) ($item['title'] ?? '');
    $part = fn (array $item) => trim((isset($item['season'], $item['episode']) ? sprintf('S%02dE%02d', $item['season'], $item['episode']) : '') . ' ' . (($item['show'] ?? '') !== '' ? $item['title'] : ''));
    $left = fn (array $item) => ($item['left'] ?? 0) > 0 ? $t(':n min left', ['n' => max(1, intdiv((int) $item['left'], 60000))]) : $t(':percent % seen', ['percent' => (int) $item['percent']]);
    // A series already in "Continue" is not also what comes next.
    $started = array_map($name, $shelves['continue']);
    $next = array_values(array_filter($shelves['next'], fn ($item) => !in_array($name($item), $started, true)));
    $rows = array_filter([
        'next' => [$t('Next episodes'), $next, $part],
        'new' => [$t('New on the server'), $shelves['new'], fn ($item) => (string) ($item['year'] ?? '')],
        'coming' => [$t('Coming soon'), $media['coming'], fn ($item) => now()->setTimestamp((int) $item['at'])->isoFormat('D MMMM')],
        'popular' => [$t('Popular now'), $shelves['popular'], fn ($item) => (string) ($item['year'] ?? '')],
    ], fn ($row) => $row[1] !== []);
@endphp
@if($shelves['continue'])
<section aria-labelledby="wa-go"><h2 id="wa-go">{{ $t('Continue watching') }}</h2>
    <ul class="wa-go">
        @foreach($shelves['continue'] as $item)
        @php($url = $item['url'] ?? '')
        <li>
            @if($item['backdrop'] ?? $item['src'])<img src="{{ $item['backdrop'] ?? $item['src'] }}" @if($item['backdropSet'] ?? null) srcset="{{ $item['backdropSet'] }}" sizes="(max-width: 40rem) 85vw, 22rem" @endif alt="" loading="lazy" decoding="async" onerror="this.remove()">@endif
            <div><b>{{ $name($item) }}</b><small>{{ implode(', ', array_filter([$part($item), $left($item), $item['server'] ?? ''])) }}</small>
                <span class="wa-bar" aria-hidden="true"><i style="width: {{ (int) $item['percent'] }}%"></i></span>
                @if($url)<a href="{{ $url }}" target="_blank" rel="noopener">{{ !empty($item['direct']) ? $t('Go on') : $t('Open the server') }}<span class="sr-only">: {{ $name($item) }}</span></a>@endif</div>
        </li>
        @endforeach
    </ul>
    @if($state('plays') === 'old')<p class="wa-note">{{ $t('From :when. Your server does not answer right now.', ['when' => $since('plays')]) }}</p>@endif
</section>
@endif
@if($state('plays') === 'away')
<p class="wa-note" role="status">{{ $t('What you have started can\'t all be read right now. Try again shortly.') }}</p>
@endif
@if($media['playing'])
<section aria-labelledby="wa-now"><h2 id="wa-now">{{ $t('Playing now') }}@if($media['streams']) <small>{{ $t(':count of :all streams', ['count' => min(count($media['playing']), $media['streams']), 'all' => $media['streams']]) }}</small>@endif</h2>
    <ul class="wa-list">
        @foreach($media['playing'] as $stream)
        <li><span><b>{{ $stream['title'] }}</b><small>{{ implode(', ', array_filter([$stream['episode'], $stream['device'], $stream['server'], $stream['user'], $stream['paused'] ? $t('paused') : ''])) }}</small></span>
            @if($stream['id'] !== '')<form method="post" action="{{ route('extensions.wizarr.devices') }}">@csrf<input type="hidden" name="stop" value="{{ $stream['id'] }}"><button type="submit">{{ $t('Stop') }}<span class="sr-only">: {{ $stream['title'] }}</span></button></form>@endif</li>
        @endforeach
    </ul>
</section>
@elseif($state('playing') === 'away')
<p class="wa-note" role="status">{{ $t('What plays now can\'t be read right now.') }}</p>
@endif
@if($media['requests'] !== null)
<section aria-labelledby="wa-asked"><h2 id="wa-asked">{{ $t('Your requests') }} <a href="{{ $media['requests']['url'] }}?view=mine">{{ $t('All requests') }}</a></h2>
    @if($media['requests']['mine'])
    <ul class="wa-list">
        @foreach($media['requests']['mine'] as $request)
        <li>
            @if($request['poster'])<img src="{{ $request['poster'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">@endif
            <div><b>{{ $request['title'] }}</b> <small>{{ $request['year'] }}</small>{!! \Paymenter\Extensions\Servers\Paywarr\RequestSteps::html($request['steps']) !!}</div>
        </li>
        @endforeach
    </ul>
    @elseif(!$media['requests']['unread'])
    <p class="wa-note">{{ $t('Missing a movie or a show? Ask for it, and follow it here.') }}</p>
    @endif
    @if($media['requests']['unread'])<p class="wa-note" role="status">{{ $t('Not all your requests could be read. Try again shortly.') }}</p>@endif
    @if($media['requests']['left'])<p class="wa-soft">{{ implode(', ', $media['requests']['left']) }}</p>@endif
</section>
@endif
@foreach($rows as $key => [$heading, $items, $says])
<section aria-labelledby="wa-{{ $key }}"><h2 id="wa-{{ $key }}">{{ $heading }}@if($key === 'coming' && $media['comingUrl']) <a href="{{ $media['comingUrl'] }}">{{ $t('See the calendar') }}</a>@endif</h2>
    <ul class="wa-films" tabindex="0" aria-labelledby="wa-{{ $key }}">
        @foreach($items as $item)
        @php($url = $item['url'] ?? '')
        <li>@if($url)<a href="{{ $url }}" target="_blank" rel="noopener">@else<div>@endif<span class="wa-cover"><img src="{{ $item['src'] ?? $item['poster'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()"></span><b>{{ $name($item) }}</b><small>{{ $says($item) }}</small>@if($url)</a>@else</div>@endif</li>
        @endforeach
    </ul>
    @if($key === 'coming' && in_array($state('coming'), ['old', 'away'], true))<p class="wa-note">{{ $t('Not everything could be read. This is what we know.') }}</p>@endif
</section>
@endforeach
@if(!isset($rows['coming']) && $state('coming') === 'away')
<p class="wa-note" role="status">{{ $t('What is coming can\'t be read right now.') }}</p>
@endif
@if(!$shelves['continue'] && !$rows && !$media['playing'] && $media['requests'] === null && !in_array('away', array_column($media['states'], 'state'), true))
<p class="wa-note">{{ $t('Nothing to show yet. What you start on your server shows up here.') }}</p>
@endif
