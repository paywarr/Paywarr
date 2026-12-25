@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="cr-wrap cr-page cr-slim">
    <header class="cr-page-h"><h1>{{ __('navigation.tickets') }}</h1><a class="cr-btn cr-go" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    @forelse($tickets as $ticket)
    @php($row = $record($ticket))
    <a class="cr-line cr-pane" href="{{ $row['url'] }}" wire:navigate>
        <h2 class="cr-h">{{ $row['title'] }}</h2>
        <x-state :tone="$row['tone']" :text="$row['status']" />
        <p>#{{ $row['number'] }}{{ $row['department'] ? ', ' . $row['department'] : '' }}. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</p>
    </a>
    @empty
    <x-blank :title="__('ticket.no_tickets')" :text="__('Ask us about a plan, a payment or your account.')" />
    @endforelse
    {{ $tickets->links() }}
</div>
