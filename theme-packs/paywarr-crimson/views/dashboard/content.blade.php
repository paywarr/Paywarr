@php($o = 'paywarr-theme::overview.')
@php($billing = (require base_path('themes/paywarr/data/overview.php'))()['billing'])
@php($media = (require base_path('themes/paywarr/data/media.php'))())
{{-- What is started fills the top of the page (media/more). Its room is kept while it is asked for, unless nothing is known to be started. --}}
@if($media['later'])<div @class(['cr-hero-at', 'cr-kept' => ($media['started'] ?? null) !== false]) id="cr-hero"></div>@endif
@include('dashboard.subscriptions')
@include('media.board')
{{-- With media servers the chart of the month is the one of what was watched (media/more). --}}
@php($paid = !$media['later'] && (require base_path('themes/paywarr/data/payments.php'))())
@if($paid)<div class="cr-sec"><x-paid /></div>@endif
<div @class(['cr-sec', 'cr-half cr-even' => $support])>
    <section class="cr-pane" aria-labelledby="cr-bills">
        <header class="cr-sec-h"><h2 class="cr-h" id="cr-bills">{{ __($o . 'billing') }}</h2><a class="cr-link" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @if($billing)<ul class="cr-paper">@foreach($billing as $row)<li><a href="{{ $row['url'] }}" wire:navigate><b>{{ $row['title'] }}<small>{{ $row['date'] }}, {{ $row['status'] }}</small></b><span class="cr-am">{{ $row['total'] }}</span></a></li>@endforeach</ul>@else<p class="cr-soft">{{ __($o . 'no_billing') }}</p>@endif
    </section>
    @if($support)<x-talk />@endif
</div>
@include('dashboard.account-summary')
{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.main') !!}<div class="cr-hook">{!! hook('pages.dashboard.paywarr') !!}</div>{!! (require base_path('themes/paywarr/data/region.php'))('dashboard.end') !!}
