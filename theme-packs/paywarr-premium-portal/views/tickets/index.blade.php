@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="pp-page">
    <header class="pp-head is-row"><h1>{{ __('navigation.tickets') }}</h1><a class="pp-button" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    <ul class="pp-list is-letters">
        @forelse($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a href="{{ $row['url'] }}" wire:navigate>
            <span class="pp-list-title"><strong>{{ $row['title'] }}</strong><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></span>
            <span class="pp-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
        </a></li>
        @empty
        <li class="pp-empty">{{ __('ticket.no_tickets') }}</li>
        @endforelse
    </ul>
    {{ $tickets->links() }}
</div>
