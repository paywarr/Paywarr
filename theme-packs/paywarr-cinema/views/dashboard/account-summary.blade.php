<nav class="cn-counts" data-pw-summary aria-label="{{ __('navigation.account') }}">
    <a href="{{ route('services') }}" wire:navigate><b>{{ $active }}</b> {{ __('dashboard.active_services') }}</a>
    <a href="{{ route('invoices') }}" wire:navigate @if($pending) class="is-due" @endif><b>{{ $pending }}</b> {{ __('dashboard.unpaid_invoices') }}</a>
    @if($support)<a href="{{ route('tickets') }}" wire:navigate><b>{{ $tickets }}</b> {{ __('dashboard.open_tickets') }}</a>@endif
</nav>
