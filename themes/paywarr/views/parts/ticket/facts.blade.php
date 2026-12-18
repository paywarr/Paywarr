<div class="font-semibold flex md:flex-col justify-between bg-primary-800 p-2 px-4 rounded-md gap-2">
    <h4 class="h-fit">{{ __('ticket.subject') }}:</h4> {{ $ticket->subject }}
</div>
<div class="font-semibold flex md:flex-col justify-between bg-primary-800 p-2 px-4 rounded-md">
    <h4>{{ __('ticket.status') }}:</h4> {{ ucfirst($ticket->status) }}
</div>
<div class="font-semibold flex md:flex-col justify-between bg-primary-800 p-2 px-4 rounded-md">
    <h4>{{ __('ticket.priority') }}:</h4> {{ ucfirst($ticket->priority) }}
</div>
<div class="font-semibold flex md:flex-col justify-between bg-primary-800 p-2 px-4 rounded-md">
    <h4>{{ __('ticket.created_at') }}:</h4> {{ $ticket->created_at->diffForHumans() }}
</div>
@if ($ticket->department)
<div class="font-semibold flex md:flex-col justify-between bg-primary-800 p-2 px-4 rounded-md">
    <h4>{{ __('ticket.department') }}:</h4>
    {{ $ticket->department }}
</div>
@endif
