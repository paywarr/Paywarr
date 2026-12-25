@php($row = (require base_path('themes/paywarr/data/records.php'))['ticket']($ticket))
<div class="cr-wrap cr-page">
    <x-back :href="route('tickets')">{{ __('navigation.tickets') }}</x-back>
    <div class="cr-prod">
        <section class="cr-pane cr-thread cr-chat" aria-labelledby="cr-ticket">
            <header class="cr-sec-h"><h1 class="cr-h2" id="cr-ticket">{{ $row['title'] }}</h1><x-state :tone="$row['tone']" :text="$row['status']" /></header>
            @include('parts.ticket.thread')
            <div class="cr-fields">@include('parts.ticket.reply')</div>
        </section>
        <aside class="cr-pane cr-side" aria-labelledby="cr-facts">
            <h2 class="cr-h" id="cr-facts">{{ __('ticket.ticket_details') }}</h2>
            @include('parts.ticket.facts')
        </aside>
    </div>
</div>
