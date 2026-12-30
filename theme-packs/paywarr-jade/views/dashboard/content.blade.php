@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($talk = (require base_path('themes/paywarr/data/talk.php'))())
@include('dashboard.subscriptions')
@include('media.board')
{{-- With media servers the page is about what is on them (media/more); without, the year's payments have the room. --}}
@if(!$media['later'] && (require base_path('themes/paywarr/data/payments.php'))())<x-faders />@endif
<div @class(['jd-cols is-wide' => $talk])>
    <section class="jd-open" aria-labelledby="jd-billing">
        <header class="jd-top"><h2 id="jd-billing">{{ __($o . 'billing') }}</h2><a class="jd-link" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @if($billing)<ul class="jd-rows">@foreach($billing as $row)<x-bill :$row />@endforeach</ul>@else<p class="jd-mut">{{ __($o . 'no_billing') }}</p>@endif
    </section>
    @if($talk)
    <section class="jd-plate jd-pad" aria-labelledby="jd-talk">
        <header class="jd-top"><h2 id="jd-talk">{{ $talk['title'] }}</h2></header>
        <div class="jd-talk-on">@foreach($talk['messages'] as $message)<p @class(['is-mine' => $message['mine']])><small>{{ $message['name'] }}, {{ $message['when'] }}</small>{{ $message['text'] }}</p>@endforeach</div>
        <div class="jd-acts"><a class="jd-btn is-alt is-small" href="{{ $talk['url'] }}" wire:navigate>{{ __('ticket.reply') }}</a></div>
    </section>
    @endif
</div>
@include('dashboard.account-summary')
{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.main') !!}<div class="jd-hook">{!! hook('pages.dashboard.paywarr') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.end') !!}
