<h2 class="hub-account-heading" style="margin:2rem 0 .8rem;font-size:13px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;opacity:.7">{{ $danish ? 'Konto' : 'Account' }}</h2>
<div class="hub-dashboard-grid" data-pw-summary>
    <a class="hub-tile hub-stat services" href="{{ route('services') }}" wire:navigate><h2>{{ __('dashboard.active_services') }}</h2><strong class="hub-number">{{ $active }}</strong></a>
    <a class="hub-tile hub-stat" href="{{ route('invoices') }}" wire:navigate><h2>{{ __('dashboard.unpaid_invoices') }}</h2><strong class="hub-number">{{ $pending }}</strong></a>
    @if($support)
    <a class="hub-tile hub-stat" href="{{ route('tickets') }}" wire:navigate><h2>{{ __('dashboard.open_tickets') }}</h2><strong class="hub-number">{{ $user->tickets()->where('status', '!=', 'closed')->count() }}</strong></a>
    @endif
</div>
