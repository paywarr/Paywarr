@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
<dl class="jd-figs jd-well" data-pw-summary>
    <div><dt><a href="{{ route('services') }}" wire:navigate>{{ __('dashboard.active_services') }}</a></dt><dd>{{ $active }}</dd></div>
    <div><dt><a href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.unpaid_invoices') }}</a></dt><dd>{{ $pending }}</dd></div>
    @if($support)<div><dt><a href="{{ route('tickets') }}" wire:navigate>{{ __('dashboard.open_tickets') }}</a></dt><dd>{{ $tickets }}</dd></div>@endif
    <div><dt>{{ __($o . 'outstanding') }}</dt><dd>{{ $outstanding ? implode(' + ', $outstanding) : __($o . 'nothing_due') }}</dd></div>
</dl>
