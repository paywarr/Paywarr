@php($row = (require base_path('themes/paywarr/data/records.php'))['ticket']($ticket))
<div class="nv-wrap">
    <a class="nv-back" href="{{ route('tickets') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.tickets') }}</a>
    <header class="nv-head"><div><h1>{{ $row['title'] }}</h1></div><span class="nv-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></header>
    <div class="nv-cols is-side">
        <section class="nv-talk">@include('parts.ticket.thread')<div class="nv-pane nv-write">@include('parts.ticket.reply')</div></section>
        <aside class="nv-pane nv-ticket-facts" aria-labelledby="nv-ticket-facts"><header><h2 id="nv-ticket-facts">{{ __('ticket.ticket_details') }}</h2></header>@include('parts.ticket.facts')</aside>
    </div>
</div>
