@php(require base_path('themes/paywarr/data/texts.php'))
@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="jd-page">
    <header class="jd-head"><h1 id="jd-tickets">{{ __('paywarr-theme::overview.places.support') }}</h1><a class="jd-btn" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    <x-places-under key="support" />
    @if($tickets->isEmpty())
    <x-blank :title="__('ticket.no_tickets')" />
    @else
    <ul class="jd-rack jd-well" aria-labelledby="jd-tickets">
        @foreach($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a class="jd-unit is-talk jd-rim" href="{{ $row['url'] }}" wire:navigate><b>{{ $row['title'] }}</b><x-state :tone="$row['tone']" :text="$row['status']" /><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></a></li>
        @endforeach
    </ul>
    @endif
    {{ $tickets->links() }}
</div>
