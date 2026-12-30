@php(require base_path('themes/paywarr/data/texts.php'))
@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="em-page">
    <header class="em-head"><h1 id="em-tickets">{{ __('paywarr-theme::overview.places.support') }}</h1><a class="em-btn" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    <x-places-under key="support" />
    @if($tickets->isEmpty())
    <x-blank :title="__('ticket.no_tickets')" />
    @else
    <div class="em-card"><ul class="em-rows is-talk" aria-labelledby="em-tickets">
        @foreach($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a href="{{ $row['url'] }}" wire:navigate><b>{{ $row['title'] }}</b><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif</small><span class="em-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><small class="em-sum">{{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></a></li>
        @endforeach
    </ul></div>
    @endif
    {{ $tickets->links() }}
</div>
