@php($o = 'paywarr-theme::overview.')
@php($all = (require base_path('themes/paywarr/data/overview.php'))())
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($coming = collect($all['renewals'])->filter(fn ($row) => $row['renews'] && $row['days'] !== null))
@include('dashboard.subscriptions')
@include('media.board')
{{-- One alone is said by the rack already. --}}
@if($coming->count() > 1)
<section class="cr-sec" aria-labelledby="cr-coming">
    <header class="cr-sec-h"><h2 class="cr-h" id="cr-coming">{{ __($o . 'renewals') }}</h2><a class="cr-link" href="{{ route('invoices') }}" wire:navigate>{{ __($o . 'billing') }}</a></header>
    <x-rail :rows="$coming" />
</section>
@endif
{{-- With media servers the chart of the month is the one of what was watched (media/more). --}}
@php($paid = !$media['later'] && (require base_path('themes/paywarr/data/payments.php'))())
@if($paid || $support)
<div @class(['cr-sec', 'cr-half' => $paid && $support])>
    @if($paid)<x-paid />@endif
    @if($support)<x-talk />@endif
</div>
@endif
@include('dashboard.account-summary')
<div class="cr-hook">{!! hook('pages.dashboard.paywarr') !!}</div>
