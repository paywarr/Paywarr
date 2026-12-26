@php($t = '\Paymenter\Extensions\Servers\Paywarr\Paywarr::t')
@php($running = array_values(array_filter($media['services'], fn ($row) => !$row['extra'] && $row['servers'])))
@if($running)
<section class="pd-card" aria-labelledby="pd-servers">
    <header class="pd-ch"><h2 id="pd-servers">{{ __('Your servers') }}</h2><nav class="pd-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav></header>
    <ul class="pd-servers">
        @foreach($running as $row)
        @foreach($row['servers'] as $server)
        @php($link = $server['open'] ?? $server['create'])
        <li>
            <span class="pd-grow"><b>{{ $server['name'] }}</b><small>{{ implode(', ', array_filter([strcasecmp($server['name'], $server['type']) ? ucfirst($server['type']) : '', $row['streams'] ? trans_choice(':count stream|:count streams', $row['streams']) : ''])) }}</small></span>
            <span class="pd-st" data-tone="{{ $server['up'] === null ? 'unknown' : ($server['up'] ? 'success' : 'error') }}">{{ $server['up'] === null ? __('Not checked') : ($server['up'] ? __('running') : __('not answering')) }}</span>
            @if($link)<a class="pd-btn is-flat" href="{{ $link['url'] }}" target="_blank" rel="noopener" aria-label="{{ $link['label'] }}: {{ $server['name'] }}">{{ $server['open'] ? __('Open') : __('Create your user') }}</a>@endif
        </li>
        @endforeach
        @endforeach
    </ul>
</section>
@elseif($media['links'] && $media['services'])
<nav class="pd-ways" aria-label="{{ __('Shortcuts') }}">@foreach(array_filter($media['links']) as $link)<a href="{{ $link[1] }}">{{ $link[0] }}</a>@endforeach</nav>
@endif
