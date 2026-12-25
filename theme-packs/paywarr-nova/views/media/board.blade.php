{{-- What a shop with media servers adds to the dashboard (docs/media-experience.md). Without them each part is empty and nothing is drawn.
     Time runs from left to right: a lane for each server, a week back and five days ahead. media/more puts the titles on it. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($soon = collect((require base_path('themes/paywarr/data/overview.php'))()['renewals'])->filter(fn ($row) => $row['renews'] && $row['progress'] !== null)->values()[0] ?? null)
@php($running = array_values(array_filter($media['services'], fn ($row) => !$row['extra'] && $row['servers'])))
@php($servers = array_values(array_column(array_merge([], ...array_column($running, 'servers')), null, 'name')))
@php($streams = array_values(array_filter(array_column($running, 'streams'))))
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="nv-word" data-tone="warning"><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="nv-word"><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</p>
@endforeach
@if($media['later'] && $servers)
<section class="nv-board" aria-label="{{ $t('On the server') }}">
    <div class="nv-reel" tabindex="0" data-nv-reel>
        <div class="nv-reel-in" style="--nv-now: {{ round((7 + now()->secondsSinceMidnight() / 86400) / 13 * 100, 2) }}%">
            <div class="nv-daysr" aria-hidden="true">@foreach(range(-7, 5) as $at)<span @class(['is-now' => $at === 0])>{{ $at === 0 ? __('Today') : now()->addDays($at)->isoFormat($at === -7 ? 'D MMM' : 'D') }}</span>@endforeach</div>
            @foreach($servers as $server)
            @php($link = $server['open'] ?? $server['create'])
            <div class="nv-sv">
                <p><b>{{ $server['name'] }}</b><small @class(['is-off' => $server['up'] === false])>{{ implode(', ', array_filter([strcasecmp($server['name'], $server['type']) ? ucfirst($server['type']) : '', $server['up'] === null ? '' : ($server['up'] ? __('running') : __('not answering'))])) }}</small>@if($link)<a class="nv-go" href="{{ $link['url'] }}" target="_blank" rel="noopener" aria-label="{{ $link['label'] }}: {{ $server['name'] }}">{{ $server['open'] ? __('Open') : __('Create your user') }}</a>@endif</p>
                <div class="nv-tr"><i class="nv-glow" data-nv-strands="{{ $loop->index }}"></i><div id="nv-sv-{{ Str::slug($server['type'] . ' ' . $server['name']) }}"></div></div>
            </div>
            @endforeach
            <div id="nv-ahead"></div>
            <div class="nv-tonight" aria-hidden="true"><i></i></div>
        </div>
    </div>
</section>
@endif
@if($media['later'])
<div class="nv-grid nv-first">
    <div id="nv-stopped"></div>
    @if($soon)
    <x-dial :row="$soon">
        @if($streams)<div class="nv-dial-f"><p><span>{{ __('Streams at the same time') }}</span><b @if(count($streams) === 1) id="nv-streams" @endif>{{ implode(' + ', $streams) }}</b></p>@if($devices = $media['links']['devices'] ?? null)<a class="nv-go" href="{{ $devices[1] }}">{{ $devices[0] }}</a>@endif</div>@endif
    </x-dial>
    @endif
</div>
@endif
@if($media['actions'] || $media['checklist'])
<div class="nv-grid nv-even">
    @if($media['actions'])
    <section class="nv-pane" aria-labelledby="nv-todo">
        <header><h2 id="nv-todo">{{ __('For you to do') }}</h2></header>
        <ul class="nv-do">@foreach($media['actions'] as [, $text, $link, $tone])<li data-tone="{{ $tone }}"><span>{{ $text }}</span>@if($link)<a class="nv-btn is-small" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
    </section>
    @endif
    @if($media['checklist'])
    <section class="nv-pane" aria-labelledby="nv-start">
        <header><h2 id="nv-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
        <ol class="nv-do">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
    </section>
    @endif
</div>
@endif
@include('parts.media.later', ['url' => $media['later']])
@if($media['links'])
<nav class="nv-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
@if($media['community'])
<ul class="nv-gifts">
    @foreach($media['community'] as $row)
    <li class="nv-pane">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="nv-bar" aria-hidden="true"><i style="width: {{ (int) $row['percent'] }}%"></i></span>@endisset
        @isset($row['code'])<p class="nv-code">{{ $row['code'] }}</p>@endisset
        <a class="nv-go" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
