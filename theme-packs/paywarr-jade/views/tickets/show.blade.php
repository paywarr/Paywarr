@php($row = (require base_path('themes/paywarr/data/records.php'))['ticket']($ticket))
<div class="jd-page">
    <a class="jd-back" href="{{ route('tickets') }}" wire:navigate><x-ri-arrow-left-line aria-hidden="true" />{{ __('navigation.tickets') }}</a>
    <header class="jd-head"><h1>{{ $row['title'] }}</h1><x-state :tone="$row['tone']" :text="$row['status']" /></header>
    <div class="jd-cols">
        <section class="jd-talk">@include('parts.ticket.thread')<div class="jd-plate jd-pad jd-write">@include('parts.ticket.reply')</div></section>
        <aside class="jd-plate jd-pad jd-facts" aria-labelledby="jd-facts"><header class="jd-top"><h2 id="jd-facts">{{ __('ticket.ticket_details') }}</h2></header>@include('parts.ticket.facts')</aside>
    </div>
</div>
