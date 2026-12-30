{{-- The member's media servers and the way into each. Nothing at all without one. --}}
@php($servers = collect((require base_path('themes/paywarr/data/media.php'))()['services'])->pluck('servers')->flatten(1)->filter(fn ($server) => $server['open'])->unique(fn ($server) => $server['open']['url'])->values())
@if($servers->isNotEmpty())
<details class="pw-more cr-srv" x-data x-on:click.outside="$el.open = false" x-on:keydown.escape="$el.open = false; $el.firstElementChild.focus()">
    <summary aria-label="{{ __('Servers') }}" title="{{ __('Servers') }}"><x-ri-server-line class="size-5" aria-hidden="true" /><span class="cr-leds" aria-hidden="true">@foreach($servers->take(4) as $server)<i @class(['cr-off' => $server['up'] === false])></i>@endforeach</span><span class="cr-t">{{ __('Servers') }}</span></summary>
    <div>
        @foreach($servers as $server)
        <a href="{{ $server['open']['url'] }}" target="_blank" rel="noopener">{{ $server['open']['label'] }}<small><x-running :$server /></small></a>
        @endforeach
    </div>
</details>
@endif
