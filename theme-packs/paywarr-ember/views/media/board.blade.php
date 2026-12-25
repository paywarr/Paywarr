{{-- What a shop with media servers adds to the dashboard (docs/media-experience.md). Without them each part is empty and nothing is drawn. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($running = array_values(array_filter($media['services'], fn ($row) => !$row['extra'] && $row['servers'])))
{{-- In the shop's own arrangement there is no page around this with places for what comes later. --}}
@if($media['later'] && empty($around))<div class="em-slot" id="em-hot"></div>@endif
@foreach(array_slice($media['notices'], 0, 2) as $notice)
<p class="em-card em-word" data-tone="warning"><b>{{ $notice['title'] }}</b> {{ Str::limit($notice['text'], 160) }}</p>
@endforeach
@foreach(array_slice($media['planned'], 0, 1) as $notice)
<p class="em-card em-word"><b>{{ $notice['title'] }}</b> {{ date('j M, H:i', $notice['starts']) }}</p>
@endforeach
@if($running)
{{-- A metal plate for each server the customer has a user on; without one it is still unworked. --}}
<ul class="em-tins" aria-label="{{ $t('On the server') }}">
    @foreach($running as $row)
    @foreach($row['servers'] as $server)
    @php($link = $server['open'] ?? $server['create'])
    <li @class(['em-tin', 'is-off' => !$server['users']])>
        <p class="em-tin-h"><span class="em-tin-m" aria-hidden="true">{{ Str::upper(Str::substr($server['type'] ?: $server['name'], 0, 1)) }}</span><span @class(['is-down' => $server['up'] === false])>{{ $server['users'] ? ($server['up'] === null ? '' : ($server['up'] ? __('Running') : __('Not answering'))) : __('No user yet') }}</span></p>
        <div><p><b>{{ $server['name'] }}</b><small>{{ implode(', ', array_filter([strcasecmp($server['name'], $server['type']) ? ucfirst($server['type']) : '', $server['users'] ? trans_choice(':count user|:count users', count($server['users'])) : ''])) }}</small></p>
        @if($link)<a class="em-tin-a" href="{{ $link['url'] }}" target="_blank" rel="noopener" aria-label="{{ $link['label'] }}: {{ $server['name'] }}">{{ $server['open'] ? __('Open') : __('Create user') }}</a>@endif</div>
    </li>
    @endforeach
    @endforeach
</ul>
@endif
@if($media['actions'])
<section class="em-card" aria-labelledby="em-todo">
    <header><h2 id="em-todo">{{ __('For you to do') }}</h2></header>
    <ul class="em-do">@foreach($media['actions'] as [, $text, $link, $tone])<li data-tone="{{ $tone }}"><span>{{ $text }}</span>@if($link)<a class="em-btn is-small" href="{{ $link[1] }}">{{ $link[0] }}</a>@endif</li>@endforeach</ul>
</section>
@endif
@if($media['checklist'])
<section class="em-card" aria-labelledby="em-start">
    <header><h2 id="em-start">{{ $t('Getting started') }}</h2>@if($media['checklistClose'])@include('parts.media.dismiss', ['url' => $media['checklistClose']])@endif</header>
    <ol class="em-do">@foreach($media['checklist'] as [$text, $ready, $url])<li @class(['is-done' => $ready])><a href="{{ $url }}">{{ $text }}@if($ready)<span class="sr-only"> ({{ __('done') }})</span>@endif</a></li>@endforeach</ol>
</section>
@endif
@if($media['later'] && empty($around))<div class="em-slot" id="em-live"></div><div class="em-slot" id="em-week"></div><div class="em-slot" id="em-asked"></div>@endif
@include('parts.media.later', ['url' => $media['later']])
@if($media['links'])
<nav class="em-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a class="em-go" href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
@if($media['community'])
<ul class="em-gifts">
    @foreach($media['community'] as $row)
    <li class="em-card">
        <h3>{{ $row['title'] }}</h3>
        <p>{{ $row['text'] }}@if($row['note'] ?? '') <b>{{ $row['note'] }}</b>@endif</p>
        @isset($row['percent'])<span class="em-heat-line" aria-hidden="true"><i style="width: {{ (int) $row['percent'] }}%"></i></span>@endisset
        @isset($row['code'])<p class="em-code">{{ $row['code'] }}</p>@endisset
        <a class="em-go" href="{{ $row['button'][1] }}">{{ $row['button'][0] }}</a>
    </li>
    @endforeach
</ul>
@endif
