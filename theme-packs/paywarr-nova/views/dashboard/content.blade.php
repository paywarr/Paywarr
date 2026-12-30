@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($sells = (bool) (require base_path('themes/paywarr/data/media.php'))()['later'])
@php($days = (require base_path('themes/paywarr/data/days.php'))(-7, 28))
@php($talk = (require base_path('themes/paywarr/data/talk.php'))())
@if($days || $sells)<x-river :days="$days" :from="-7" :to="28" :later="$sells" />@endif
<div class="nv-mine">
    @include('dashboard.subscriptions')
    @if($sells)<div id="nv-req"></div>@endif
</div>
@include('media.board')
{{-- With media servers the page is about what is on them (media/more); without, the year's payments have the room. --}}
@if(!$sells && (require base_path('themes/paywarr/data/payments.php'))())<x-spending />@endif
<div class="nv-grid nv-even">
    <section class="nv-pane nv-bills" aria-labelledby="nv-billing">
        <header><h2 id="nv-billing">{{ __($o . 'billing') }}</h2><a class="nv-go" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @if($billing)<ul class="nv-rows">@foreach($billing as $row)<x-bill :row="$row" />@endforeach</ul>@else<p class="nv-mut">{{ __($o . 'no_billing') }}</p>@endif
    </section>
    @if($support)
    <section class="nv-pane" aria-labelledby="nv-support">
        <header><h2 id="nv-support">{{ $talk['title'] ?? __('navigation.tickets') }}</h2></header>
        @if($talk)
        <div class="nv-said">@foreach($talk['messages'] as $message)<p @class(['is-mine' => $message['mine']])><small>{{ $message['name'] }}, {{ $message['when'] }}</small>{{ $message['text'] }}</p>@endforeach</div>
        @else<p class="nv-mut">{{ __($o . 'answers') }}</p>@endif
        <a class="nv-btn is-quiet" href="{{ $talk['url'] ?? route('tickets.create') }}" wire:navigate>{{ $talk ? __('ticket.reply') : __('ticket.create_ticket') }}</a>
    </section>
    @endif
</div>
@include('dashboard.account-summary')
{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.main') !!}<div class="nv-hook">{!! hook('pages.dashboard.paywarr') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.end') !!}
