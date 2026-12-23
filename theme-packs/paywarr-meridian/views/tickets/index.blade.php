@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="mr-page">
    <header class="mr-head is-row"><h1 id="mr-tickets">{{ __('navigation.tickets') }}</h1><a class="mr-button" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    <ul class="mr-list is-letters" aria-labelledby="mr-tickets">
        @forelse($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a href="{{ $row['url'] }}" wire:navigate>
            <span class="mr-list-title"><strong>{{ $row['title'] }}</strong><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></span>
            <span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
        </a></li>
        @empty
        <li class="mr-empty">{{ __('ticket.no_tickets') }}</li>
        @endforelse
    </ul>
    {{ $tickets->links() }}
</div>
