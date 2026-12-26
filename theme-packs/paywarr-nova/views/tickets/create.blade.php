<div class="nv-page is-narrow">
    <a class="nv-back" href="{{ route('tickets') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.tickets') }}</a>
    <header class="nv-head"><h1 id="nv-ticket">{{ __('ticket.create_ticket') }}</h1></header>
    @include('parts.ticket.first')
    <section class="nv-pane nv-fields is-pairs" aria-labelledby="nv-ticket">@include('parts.ticket.form')</section>
</div>
