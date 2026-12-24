@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="nv-page is-narrow">
    <header class="nv-head"><h1 id="nv-tickets">{{ __('navigation.tickets') }}</h1><a class="nv-btn" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    @if($tickets->isEmpty())
    <x-blank :title="__('ticket.no_tickets')" />
    @else
    <ul class="nv-talks" aria-labelledby="nv-tickets">
        @foreach($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a href="{{ $row['url'] }}" wire:navigate><b>{{ $row['title'] }}</b><span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></a></li>
        @endforeach
    </ul>
    @endif
    {{ $tickets->links() }}
</div>
