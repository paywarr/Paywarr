<div class="em-page is-narrow">
    <header class="em-head"><h1 id="em-ticket">{{ __('ticket.create_ticket') }}</h1><a class="em-back" href="{{ route('tickets') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.tickets') }}</a></header>
    @include('parts.ticket.first')
    <section class="em-card em-fields is-pairs" aria-labelledby="em-ticket">@include('parts.ticket.form')</section>
</div>
