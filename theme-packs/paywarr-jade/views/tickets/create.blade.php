<div class="jd-page is-narrow">
    <a class="jd-back" href="{{ route('tickets') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.tickets') }}</a>
    <header class="jd-head"><h1 id="jd-ticket">{{ __('ticket.create_ticket') }}</h1></header>
    @include('parts.ticket.first')
    <section class="jd-plate jd-pad jd-fields is-pairs" aria-labelledby="jd-ticket">@include('parts.ticket.form')</section>
</div>
