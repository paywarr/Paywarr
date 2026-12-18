<div class="pp-page">
    <header class="pp-head"><p class="pp-note">#{{ $ticket->id }}</p><h1>{{ $ticket->subject }}</h1></header>
    <div class="pp-split">
        <section class="pp-split-main pp-thread">@include('parts.ticket.thread')<div class="pp-reply">@include('parts.ticket.reply')</div></section>
        <aside class="pp-sheet pp-facts"><h2>{{ __('ticket.ticket_details') }}</h2>@include('parts.ticket.facts')</aside>
    </div>
</div>
