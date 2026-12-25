@props(['row', 'manage' => true])
{{-- The ways into a service: each media server that has a user of yours, or the one to make first. The first is the main button. --}}
@php($ways = collect($row['media']['servers'] ?? [])->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->unique('url')->values())
@foreach($ways as $way)
<a @class(['cr-btn', 'cr-go' => $loop->first]) href="{{ $way['url'] }}" target="_blank" rel="noopener">@if($loop->first)<x-ri-play-fill aria-hidden="true" />@endif{{ $way['label'] }}</a>
@endforeach
@if($manage)<a @class(['cr-btn', 'cr-go' => $ways->isEmpty()]) href="{{ $row['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $row['title'] }}</span></a>@endif
