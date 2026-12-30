@php($all = (require base_path('themes/paywarr/data/overview.php'))())
<section class="cr-lib cr-well cr-sec" data-pw-summary aria-label="{{ __('navigation.account') }}">
    <p><span class="cr-num">{{ $active }}</span><a href="{{ route('services') }}" wire:navigate>{{ __('dashboard.active_services') }}</a></p>
    <p><span class="cr-num">{{ $pending }}</span><a href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.unpaid_invoices') }}</a></p>
    @if($support)<p><span class="cr-num">{{ $tickets }}</span><a href="{{ route('tickets') }}" wire:navigate>{{ __('dashboard.open_tickets') }}</a></p>@endif
    <p><span class="cr-num">{{ implode(' + ', $all['outstanding']) ?: __('paywarr-theme::overview.nothing_due') }}</span>@if($all['outstanding']){{ __('paywarr-theme::overview.outstanding') }}@endif</p>
</section>
