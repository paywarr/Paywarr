<div class="mr-page is-narrow">
    <header class="mr-head"><h1 id="mr-ticket-new">{{ __('ticket.create_ticket') }}</h1><p class="mr-muted">{{ __('Write to us as you would to a person. One reads it.') }}</p></header>
    @include('parts.ticket.first')
    <section class="mr-sheet mr-fields is-pairs" aria-labelledby="mr-ticket-new">@include('parts.ticket.form')</section>
</div>
