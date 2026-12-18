@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="cn-page">
    <div class="cn-row cn-between"><h1>{{ __('navigation.tickets') }}</h1><a class="cn-button" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></div>
    <div class="cn-roll is-talk">
        @forelse($tickets as $ticket)
        @php($row = $record($ticket))
        <a href="{{ $row['url'] }}" wire:navigate><span data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><span><strong>{{ $row['title'] }}</strong> {{ $row['department'] }}</span><time>{{ $row['activity'] }}</time></a>
        @empty
        <p class="cn-nothing">{{ __('ticket.no_tickets') }}</p>
        @endforelse
    </div>
    {{ $tickets->links() }}
</div>
