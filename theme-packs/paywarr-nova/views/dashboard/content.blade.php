@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($soon = collect($renewals)->filter(fn ($row) => $row['renews'] && $row['progress'] !== null)->values()[0] ?? null)
@if($renewals)
<x-timeline :rows="$renewals" />
@else
<x-blank :title="__('services.no_services')"><a class="nv-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></x-blank>
@endif
<div class="nv-grid">
    <x-spending />
    @if($soon)
    <a class="nv-dial" href="{{ $soon['url'] }}" wire:navigate style="--nv-v: {{ $soon['progress'] }}">
        <h2>{{ __($o . 'next_renewal') }}</h2>
        <span class="nv-ring"><b>{{ $soon['days'] }}</b><small>{{ trans_choice($o . 'days', $soon['days']) }}</small></span>
        <span class="nv-dial-to"><b>{{ $soon['title'] }}</b><small>{{ $soon['renews'] }}</small><strong>{{ $soon['price'] }}</strong></span>
    </a>
    @endif
    <section class="nv-pane nv-bills" aria-labelledby="nv-billing">
        <header><h2 id="nv-billing">{{ __($o . 'billing') }}</h2><a class="nv-go" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @if($billing)<ul class="nv-rows">@foreach($billing as $row)<x-bill :row="$row" />@endforeach</ul>@else<p class="nv-mut">{{ __($o . 'no_billing') }}</p>@endif
    </section>
    <div class="nv-stack">
    @if($support)
    <section class="nv-bubble" aria-labelledby="nv-support">
        <h2 id="nv-support">{{ __('navigation.tickets') }}</h2>
        <p>{{ $tickets ? trans_choice($o . 'waiting', $tickets, ['count' => $tickets]) : __($o . 'answers') }}</p>
        <a class="nv-btn is-quiet" href="{{ $tickets ? route('tickets') : route('tickets.create') }}" wire:navigate>{{ $tickets ? __('dashboard.view_all') : __('ticket.create_ticket') }}</a>
    </section>
    @endif
    @include('dashboard.account-summary')
    </div>
</div>
<div class="nv-hook">{!! hook('pages.dashboard.paywarr') !!}</div>
