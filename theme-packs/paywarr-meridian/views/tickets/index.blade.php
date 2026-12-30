@php($o = 'paywarr-theme::overview.')
@php(require base_path('themes/paywarr/data/texts.php'))
@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="mr-page">
    <header class="mr-head is-row"><h1 id="mr-tickets">{{ __($o . 'places.support') }}</h1><a class="mr-button" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    <x-places-under key="support" />
    @if($tickets->isEmpty())
    <x-blank :title="__('ticket.no_tickets')" :text="__($o . 'answers')" />
    @else
    <ul class="mr-list is-letters" aria-labelledby="mr-tickets">
        @foreach($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a href="{{ $row['url'] }}" wire:navigate>
            <span class="mr-list-title"><strong>{{ $row['title'] }}</strong><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></span>
            <span class="mr-chip" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
        </a></li>
        @endforeach
    </ul>
    @endif
    {{ $tickets->links() }}
</div>
