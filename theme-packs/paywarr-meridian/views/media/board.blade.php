{{-- What a shop with media servers adds to the dashboard (docs/media-experience.md). Without them each part is empty and nothing is drawn. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($next = (require base_path('themes/paywarr/data/overview.php'))()['renewals'][0] ?? null)
@php($running = array_values(array_filter($media['services'], fn ($row) => !$row['extra'] && $row['servers'])))
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="mr-word" data-tone="warning"><span class="mr-dot" aria-hidden="true"></span><span><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</span></p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="mr-word"><span class="mr-dot" aria-hidden="true"></span><span><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</span></p>
@endforeach
@php($streams = count(array_filter(array_column($running, 'streams'))))
@if($running)
<ul class="mr-orbits" aria-label="{{ $t('On the server') }}">
    @foreach($running as $row)
    @foreach($row['servers'] as $server)
    @php($link = $server['open'] ?? $server['create'])
    <li>
        {{-- Closed while it runs, open when it does not; a thin ring when nobody has looked. --}}
        <x-ring :percent="$server['up'] === null ? 0 : ($server['up'] ? 100 : 24)" :tone="$server['up'] === false ? 'warning' : 'mint'">@if($server['up'])<circle class="mr-core" cx="26" cy="26" r="4" />@endif</x-ring>
        <p><b>{{ $server['name'] }}</b><span>{{ implode(', ', array_filter([strcasecmp($server['name'], $server['type']) ? ucfirst($server['type']) : '', $server['up'] === null ? '' : ($server['up'] ? __('running') : __('not answering'))])) ?: $row['name'] }}</span>@if($link)<a class="mr-text-link" href="{{ $link['url'] }}" target="_blank" rel="noopener" aria-label="{{ $link['label'] }}: {{ $server['name'] }}">{{ $server['open'] ? __('Open') : __('Create your user') }}</a>@endif</p>
    </li>
    @endforeach
    @if($row['streams'])
    <li @if($streams === 1) id="mr-streams" @endif>
        <x-ring :percent="0" />
        <p><b>{{ trans_choice(':count stream|:count streams', $row['streams']) }}</b><span>{{ __('at the same time') }}</span>@if($devices = $media['links']['devices'] ?? null)<a class="mr-text-link" href="{{ $devices[1] }}">{{ $devices[0] }}</a>@endif</p>
    </li>
    @endif
    @endforeach
    @if($next && $next['days'] !== null)
    <li>
        <x-ring :percent="(int) round(100 * (1 - ($next['progress'] ?? 0)))" />
        <p><b>{{ trans_choice('paywarr-theme::overview.in_days', $next['days'], ['count' => $next['days']]) }}</b><span>{{ __('services.renews_on') }} {{ $next['renews'] }}</span><a class="mr-text-link" href="{{ $next['url'] }}" wire:navigate>{{ $next['price'] }}</a></p>
    </li>
    @endif
</ul>
@endif
@if($media['actions'] || $media['checklist'])
<div class="mr-pair">
    @if($media['actions'])
    <section class="mr-panel" aria-labelledby="mr-todo">
        <header class="mr-panel-head"><h2 id="mr-todo">{{ __('For you to do') }}</h2></header>
        <ul class="mr-do">@foreach($media['actions'] as [, $text, $link, $tone])<li><span class="mr-dot" data-tone="{{ $tone }}" aria-hidden="true"></span><span>{{ $text }}</span>@if($link)<a class="mr-button is-small" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
    </section>
    @endif
    @if($media['checklist'])
    <section class="mr-panel" aria-labelledby="mr-start">
        <header class="mr-panel-head"><h2 id="mr-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
        <ol class="mr-do">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><x-moon :light="$ready ? 100 : 0" /><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
    </section>
    @endif
</div>
@endif
@include('parts.media.later', ['url' => $media['later']])
@if($media['links'])
<nav class="mr-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
@if($media['community'])
<ul class="mr-gifts">
    @foreach($media['community'] as $row)
    <li class="mr-panel">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="mr-meter" role="presentation"><span style="--p: {{ $row['percent'] / 100 }}"></span></span>@endisset
        @isset($row['code'])<p class="mr-code">{{ $row['code'] }}</p>@endisset
        <a class="mr-text-link" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
