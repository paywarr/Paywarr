<div class="hub hub-page hub-tickets-show">
    <div class="hub-tile hub-support-thread p-6 mt-2">
        <h1 class="text-2xl font-semibold">Ticket #{{ $ticket->id }} - {{ $ticket->subject }}</h1>

        <div class="md:grid grid-cols-4 flex flex-col gap-4">
            <div class="md:col-span-3">
                @include('parts.ticket.thread')
                <!-- Reply Form -->
                <div class="mt-4">
                    @include('parts.ticket.reply')
                </div>

            </div>

            <div class="md:order-last order-first w-full col-span-3 sm:col-auto">
                <!-- Show subject and status -->
                <div class="flex flex-col w-full col-span-1">
                    <h2 class="text-2xl font-semibold bg-primary-800 p-2 px-4 rounded-md mb-2">
                        {{ __('ticket.ticket_details') }}
                    </h2>
                    @include('parts.ticket.facts')
                </div>
            </div>
        </div>
    </div>
</div>
