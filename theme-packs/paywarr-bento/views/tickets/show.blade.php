<div class="bn-page bn-talk">
    <header class="bn-tile is-blue"><h1>{{ $ticket->subject }}</h1></header>
    <aside class="bn-tile">@include('parts.ticket.facts')</aside>
    <div class="bn-tile bn-talk-thread">@include('parts.ticket.thread')</div>
    <div class="bn-tile bn-talk-reply">@include('parts.ticket.reply')</div>
</div>
