<div class="cr-wrap cr-page cr-slim">
    <x-back :href="route('tickets')">{{ __('navigation.tickets') }}</x-back>
    @include('parts.ticket.first')
    <section class="cr-pane cr-d1 cr-pad cr-fields" aria-labelledby="cr-ask">
        <h1 class="cr-h2" id="cr-ask">{{ __('ticket.create_ticket') }}</h1>
        @include('parts.ticket.form')
    </section>
</div>
