@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="mc-page">
    <header class="mc-record"><h1>{{ __('navigation.tickets') }}</h1><div><a class="mc-button" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></div></header>
    <table class="mc-ledger">
        <thead><tr><th scope="col">{{ __('ticket.subject') }}</th><th scope="col">{{ __('ticket.department') }}</th><th scope="col">{{ __('ticket.status') }}</th><th scope="col">{{ __('ticket.last_activity') }}</th></tr></thead>
        <tbody>
            @forelse($tickets as $ticket)
            @php($row = $record($ticket))
            <tr><th scope="row"><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></th><td @class(['mc-none' => !$row['department']])>{{ $row['department'] ?: '–' }}</td><td><x-status :tone="$row['tone']">{{ $row['status'] }}</x-status></td><td>{{ $row['activity'] }}</td></tr>
            @empty
            <tr><td colspan="4">{{ __('ticket.no_tickets') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $tickets->links() }}
</div>
