<div class="bn-numbers" data-pw-summary>
    <a class="bn-tile is-blue" href="{{ route('services') }}" wire:navigate><x-ri-stack-fill aria-hidden="true" /><b>{{ $active }}</b><span>{{ __('dashboard.active_services') }}</span></a>
    <a class="bn-tile {{ $pending ? 'is-sun' : '' }}" href="{{ route('invoices') }}" wire:navigate><x-ri-bill-fill aria-hidden="true" /><b>{{ $pending }}</b><span>{{ __('dashboard.unpaid_invoices') }}</span></a>
    @if($support)<a class="bn-tile" href="{{ route('tickets') }}" wire:navigate><x-ri-chat-3-fill aria-hidden="true" /><b>{{ $tickets }}</b><span>{{ __('dashboard.open_tickets') }}</span></a>@endif
</div>
