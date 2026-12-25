@props(['row'])
{{-- What is in a service: its servers, how many may watch, who is on it. An ordinary service has its price and its dates. --}}
@php($media = $row['media'] ?? null)
@php($users = collect($media['servers'] ?? [])->pluck('users')->flatten()->unique())
<div class="cr-bays">
    @if($media && $media['servers'])
    <div>
        <p class="cr-dt">{{ trans_choice('Server|Servers', count($media['servers'])) }}</p>
        <ul class="cr-bay">@foreach($media['servers'] as $server)<li @class(['cr-down' => $server['up'] === false]) style="--cr-i: {{ $loop->index }}"><span>{{ $server['name'] }}</span><b><x-running :$server /></b></li>@endforeach</ul>
    </div>
    @endif
    @if($media && $media['streams'] > 0)
    <div>
        <p class="cr-dt">{{ __('At the same time') }}</p>
        <div class="cr-scr"><ul aria-hidden="true">@for($i = 0; $i < min(8, $media['streams']); $i++)<li style="--cr-i: {{ $i }}"></li>@endfor</ul><span>{{ trans_choice('paywarr-theme::home.streams', $media['streams']) }}</span></div>
    </div>
    @endif
    @if($media && $media['servers'])
    <dl class="cr-in1"><dt>{{ __('Users') }}</dt><dd>{{ $users->isNotEmpty() ? $users->take(6)->implode(', ') : __('None yet') }}</dd></dl>
    @if($media['seats'] > 1)<dl class="cr-in1"><dt>{{ __('Places') }}</dt><dd>{{ __(':used of :all used', ['used' => min($users->count(), $media['seats']), 'all' => $media['seats']]) }}</dd></dl>@endif
    @endif
    <dl class="cr-in1"><dt>{{ __('services.price') }}</dt><dd>{{ $row['price'] }} {{ $row['period'] }}</dd></dl>
    @if($row['renews'])<dl class="cr-in1"><dt>{{ __('services.renews_on') }}</dt><dd>{{ $row['renews'] }}</dd></dl>@endif
</div>
