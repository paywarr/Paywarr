<div class="pd-page is-narrow">
    <header class="pd-head"><div><h1 id="pd-new">{{ __('ticket.create_ticket') }}</h1><p class="pd-soft">{{ __('The answer comes here and to your mail.') }}</p></div></header>
    @include('parts.ticket.first')
    <section class="pd-card pd-native" aria-labelledby="pd-new">@include('parts.ticket.form')</section>
</div>
