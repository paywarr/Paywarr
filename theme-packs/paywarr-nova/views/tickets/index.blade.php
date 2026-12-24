@php($record = (require base_path('themes/paywarr/data/records.php'))['ticket'])
<div class="nv-wrap is-narrow">
    <header class="nv-head"><div><h1 id="nv-tickets">{{ __('navigation.tickets') }}</h1></div><a class="nv-btn is-main" href="{{ route('tickets.create') }}" wire:navigate>{{ __('ticket.create_ticket') }}</a></header>
    @if($tickets->isEmpty())
    <div class="nv-blank"><x-picture key="lake" /><div><h2>{{ __('ticket.no_tickets') }}</h2></div></div>
    @else
    <ul class="nv-pane nv-rows" aria-labelledby="nv-tickets">
        @foreach($tickets as $ticket)
        @php($row = $record($ticket))
        <li><a class="nv-li is-talk" href="{{ $row['url'] }}" wire:navigate><span><b>{{ $row['title'] }}</b><small>#{{ $row['number'] }}@if($row['department']), {{ $row['department'] }}@endif. {{ __('ticket.last_activity') }} {{ $row['activity'] }}</small></span><span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span><x-ri-arrow-right-line class="nv-i" aria-hidden="true" /></a></li>
        @endforeach
    </ul>
    @endif
    {{ $tickets->links() }}
</div>
