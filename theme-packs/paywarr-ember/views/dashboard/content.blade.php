@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($later = (bool) (require base_path('themes/paywarr/data/media.php'))()['later'])
@php($talk = (require base_path('themes/paywarr/data/talk.php'))())
{{-- media/more puts the tickets beside the wallet once the servers have answered. Without media servers the bills have the place. --}}
<div class="em-duo">
    @include('dashboard.subscriptions')
    @if($later)<div class="em-slot" id="em-tix"></div>@else @include('dashboard.bills')@endif
</div>
@include('media.board', ['around' => true])
<div class="em-duo">
    @if($later)@include('dashboard.bills')@endif
    @if($support)
    <section aria-labelledby="em-talk">
        <header class="em-over"><h2 id="em-talk">{{ $talk['title'] ?? __('navigation.tickets') }}</h2></header>
        @if($talk)
        <div class="em-said">@foreach($talk['messages'] as $message)<p @class(['is-mine' => $message['mine']])><small>{{ $message['name'] }}, {{ $message['when'] }}</small>{{ $message['text'] }}</p>@endforeach</div>
        @else<p class="em-mut">{{ __($o . 'answers') }}</p>@endif
        <a class="em-btn is-quiet" href="{{ $talk['url'] ?? route('tickets.create') }}" wire:navigate>{{ $talk ? __('ticket.reply') : __('ticket.create_ticket') }}</a>
    </section>
    @endif
</div>
<section class="em-sec">@include('dashboard.account-summary')</section>
{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.main') !!}<div class="em-hook">{!! hook('pages.dashboard.paywarr') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.end') !!}
