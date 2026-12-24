@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
<dl class="nv-figs" data-pw-summary>
    <div><dt><a href="{{ route('services') }}" wire:navigate>{{ __('dashboard.active_services') }}</a></dt><dd>{{ $active }}</dd></div>
    <div><dt><a href="{{ route('invoices') }}" wire:navigate>{{ __($o . 'outstanding') }}</a></dt><dd>@if($outstanding){{ implode(' + ', $outstanding) }}@else<small>{{ __($o . 'nothing_due') }}</small>@endif<span class="sr-only">. {{ __('dashboard.unpaid_invoices') }}: {{ $pending }}</span></dd></div>
    @if($support)<div><dt><a href="{{ route('tickets') }}" wire:navigate>{{ __('dashboard.open_tickets') }}</a></dt><dd>{{ $tickets }}</dd></div>@endif
</dl>
