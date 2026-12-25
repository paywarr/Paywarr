{{-- The plate that belongs to each key: the server itself, until media/more puts what is started on it. --}}
@php($run = fn (array $server): array => match (true) { !$server['users'] => ['inactive', __('No user yet')], $server['up'] === false => ['warning', __('Not answering')], $server['up'] === null => ['inactive', ''], default => ['success', __('Running')] })
@foreach($servers as $server)
@php($link = $server['open'] ?? $server['create'])
<section class="jd-stage jd-plate jd-rim" aria-label="{{ $server['name'] }}">
    <div id="jd-on-{{ substr(md5($server['name']), 0, 8) }}"><div class="jd-say"><div>
        <x-state :tone="$run($server)[0]" :text="$run($server)[1] ?: ucfirst($server['type'])" />
        <h2>{{ $server['name'] }}</h2>
    </div></div></div>
    <p class="jd-under"><span>{{ $server['users'] ? implode(', ', array_slice($server['users'], 0, 4)) : __('No user yet') }}</span>@if($link)<a class="jd-btn is-small{{ $server['open'] ? ' is-alt' : '' }}" href="{{ $link['url'] }}" target="_blank" rel="noopener">{{ $link['label'] }}</a>@endif</p>
</section>
@endforeach
