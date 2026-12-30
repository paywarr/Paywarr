@php($row = (require base_path('themes/paywarr/data/records.php'))['ticket']($ticket))
<div class="em-page">
    <a class="em-back" href="{{ route('tickets') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.tickets') }}</a>
    <header class="em-head"><h1>{{ $row['title'] }}</h1></header>
    <div class="em-cols">
        <div class="em-col">
            <section class="em-talk">@include('parts.ticket.thread')</section>
            <section class="em-card em-write">@include('parts.ticket.reply')</section>
        </div>
        <aside class="em-card em-ticket" aria-labelledby="em-ticket"><header><h2 id="em-ticket">{{ __('ticket.ticket_details') }}</h2><span class="em-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></header>@include('parts.ticket.facts')</aside>
    </div>
</div>
