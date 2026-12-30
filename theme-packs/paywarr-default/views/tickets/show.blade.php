@php($row = (require base_path('themes/paywarr/data/records.php'))['ticket']($ticket))
<div class="pd-page">
    <header class="pd-head"><div><h1>{{ $ticket->subject }}</h1><p class="pd-soft">#{{ $ticket->id }}</p></div><span class="pd-st" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span></header>
    <div class="pd-two">
        <section class="pd-card pd-talk">@include('parts.ticket.thread')<div class="pd-reply">@include('parts.ticket.reply')</div></section>
        <aside class="pd-card pd-native pd-facts" aria-labelledby="pd-tfacts"><h2 id="pd-tfacts">{{ __('ticket.ticket_details') }}</h2>@include('parts.ticket.facts')</aside>
    </div>
</div>
