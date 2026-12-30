<ul class="pd-count-line" data-pw-summary>
    <li><a href="{{ route('services') }}" wire:navigate><b>{{ $active }}</b> {{ __('dashboard.active_services') }}</a></li>
    <li @if($pending) data-tone="warning" @endif><a href="{{ route('invoices') }}" wire:navigate><b>{{ $pending }}</b> {{ __('dashboard.unpaid_invoices') }}</a></li>
    @if($support)<li><a href="{{ route('tickets') }}" wire:navigate><b>{{ $tickets }}</b> {{ __('dashboard.open_tickets') }}</a></li>@endif
</ul>
