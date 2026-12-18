<table class="mc-balance" data-pw-summary>
    <tbody>
        <tr><th scope="row">{{ __('dashboard.unpaid_invoices') }}</th><td>{{ $pending }}</td><td><a class="mc-link" href="{{ route('invoices') }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ __('navigation.invoices') }}</span></a></td></tr>
        <tr><th scope="row">{{ __('dashboard.active_services') }}</th><td>{{ $active }}</td><td><a class="mc-link" href="{{ route('services') }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ __('services.services') }}</span></a></td></tr>
        @if($support)<tr><th scope="row">{{ __('dashboard.open_tickets') }}</th><td>{{ $tickets }}</td><td><a class="mc-link" href="{{ route('tickets') }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ __('navigation.tickets') }}</span></a></td></tr>@endif
    </tbody>
</table>
