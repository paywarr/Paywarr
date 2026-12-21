<div class="sx-sheet">
    <section class="sx-sheet-main">
        <h1>{{ $ticket->subject }}</h1>
        @include('parts.ticket.thread')
        <div class="sx-panel">@include('parts.ticket.reply')</div>
    </section>
    <aside class="sx-receipt">@include('parts.ticket.facts')</aside>
</div>
