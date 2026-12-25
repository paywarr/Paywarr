@props(['row'])
{{-- The next renewal: sixty marks, dark as far as the period has run. $slot: what else the subscription says. --}}
@php($o = 'paywarr-theme::overview.')
<div class="nv-dial" style="--nv-v: {{ $row['progress'] }}">
    <a class="nv-dial-a" href="{{ $row['url'] }}" wire:navigate>
        <h2>{{ __($o . 'next_renewal') }}</h2>
        <span class="nv-ring"><b>{{ $row['days'] }}</b><small>{{ trans_choice($o . 'days', $row['days']) }}</small></span>
        <span class="nv-dial-to"><b>{{ $row['title'] }}</b><small>{{ $row['renews'] }}</small><strong>{{ $row['price'] }}</strong></span>
    </a>
    {{ $slot }}
</div>
