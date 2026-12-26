@props(['row', 'manage' => true])
{{-- The ways into a service: each media server that has a user of yours, or the one to make first. The first is the main button, unless something is to pay. --}}
@php($ways = collect($row['media']['servers'] ?? [])->map(fn ($server) => $server['open'] ?? $server['create'])->filter()->unique('url')->values())
@if($row['pay'])<a class="cr-btn cr-go" href="{{ $row['pay'] }}" wire:navigate>{{ __('paywarr-theme::overview.pay_now') }}<span class="sr-only"> {{ $row['title'] }}</span></a>@endif
@foreach($ways as $way)
<a @class(['cr-btn', 'cr-go' => $loop->first && !$row['pay']]) href="{{ $way['url'] }}" target="_blank" rel="noopener">@if($loop->first)<x-ri-play-fill aria-hidden="true" />@endif{{ $way['label'] }}</a>
@endforeach
@if($manage)<a @class(['cr-btn', 'cr-go' => $ways->isEmpty() && !$row['pay']]) href="{{ $row['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $row['title'] }}</span></a>@endif
