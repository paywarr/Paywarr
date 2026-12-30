@php(require base_path('themes/paywarr/data/texts.php'))
@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="pd-page">
    <header class="pd-head"><h1 id="pd-tickets">{{ __('paywarr-theme::overview.places.support') }}</h1><a class="pd-btn is-main" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    <x-places-under key="support" />
    <section class="pd-card" aria-labelledby="pd-tickets">
        <ul class="pd-rows">
            @forelse($tickets as $ticket)
            @php($row = $record($ticket))
            <li><a class="pd-row-link" href="{{ $row['url'] }}" wire:navigate><span class="pd-grow"><b>{{ $row['title'] }}</b><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></span><span class="pd-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></a></li>
            @empty
            <li class="pd-soft">{{ __('ticket.no_tickets') }}</li>
            @endforelse
        </ul>
    </section>
    {{ $tickets->links() }}
</div>
