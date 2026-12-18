<div class="cn-page cn-talk">
    <h1>{{ $ticket->subject }}</h1>
    <div class="cn-talk-facts">@include('parts.ticket.facts')</div>
    @include('parts.ticket.thread')
    @include('parts.ticket.reply')
</div>
