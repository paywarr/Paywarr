<section class="sx-stats" data-pw-summary aria-label="{{ __('navigation.account') }}">
    <a href="{{ route('services') }}" wire:navigate><span>{{ __('dashboard.active_services') }}</span><b>{{ $active }}</b></a>
    <a href="{{ route('invoices') }}" wire:navigate @if($pending) data-due @endif><span>{{ __('dashboard.unpaid_invoices') }}</span><b>{{ $pending }}</b></a>
    @if($support)<a href="{{ route('tickets') }}" wire:navigate><span>{{ __('dashboard.open_tickets') }}</span><b>{{ $tickets }}</b></a>@endif
</section>
