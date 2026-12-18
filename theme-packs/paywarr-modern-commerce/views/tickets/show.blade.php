<div class="mc-page">
    <nav class="mc-crumbs" aria-label="{{ __('Breadcrumb') }}"><a href="{{ route('tickets') }}" wire:navigate>{{ __('navigation.tickets') }}</a> <span>#{{ $ticket->id }}</span></nav>
    <h1>{{ $ticket->subject }}</h1>
    <div class="mc-case">
        <div class="mc-case-facts">@include('parts.ticket.facts')</div>
        <div class="mc-case-talk">@include('parts.ticket.thread')@include('parts.ticket.reply')</div>
    </div>
</div>
