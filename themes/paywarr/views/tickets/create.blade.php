<div class="hub hub-page hub-ticket-create">
    <h1 class="text-2xl font-semibold mb-2">{{ __('ticket.create_ticket') }}</h1>
    @include('parts.ticket.first')
    <div class="hub-ticket-fields grid grid-cols-2 gap-4">
        @include('parts.ticket.form')
    </div>
</div>
