<div class="mr-page">
    <header class="mr-head"><p class="mr-note">#{{ $ticket->id }}</p><h1>{{ $ticket->subject }}</h1></header>
    <div class="mr-split">
        <section class="mr-split-main mr-thread">@include('parts.ticket.thread')<div class="mr-reply">@include('parts.ticket.reply')</div></section>
        <aside class="mr-sheet mr-facts" aria-labelledby="mr-ticket-facts"><h2 id="mr-ticket-facts">{{ __('ticket.ticket_details') }}</h2>@include('parts.ticket.facts')</aside>
    </div>
</div>
