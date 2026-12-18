@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="bn-page">
    <h1>{{ __('navigation.tickets') }}</h1>
    <div class="bn-chats">
        <a class="bn-tile is-blue bn-new" href="{{ route('tickets.create') }}" wire:navigate><x-ri-add-line aria-hidden="true" /><h2>{{ __('ticket.create_ticket') }}</h2></a>
        @forelse($tickets as $ticket)
        @php($row = $record($ticket))
        <a class="bn-tile" href="{{ $row['url'] }}" wire:navigate><span class="bn-state" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><h2>{{ $row['title'] }}</h2><small>{{ $row['department'] }} {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></a>
        @empty
        <div class="bn-tile bn-none"><h2>{{ __('ticket.no_tickets') }}</h2></div>
        @endforelse
    </div>
    {{ $tickets->links() }}
</div>
