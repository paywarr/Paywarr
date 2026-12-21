@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="sx-plain">
    <header class="sx-plain-head"><h1>{{ __('navigation.tickets') }}</h1><a class="sx-btn" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    <ol class="sx-ledger is-help">
        @forelse($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a href="{{ $row['url'] }}" wire:navigate><em data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</em><span><b>{{ $row['title'] }}</b><small>{{ $row['department'] }}</small></span><time>{{ $row['activity'] }}</time></a></li>
        @empty
        <li class="sx-empty">{{ __('ticket.no_tickets') }}</li>
        @endforelse
    </ol>
    {{ $tickets->links() }}
</div>
