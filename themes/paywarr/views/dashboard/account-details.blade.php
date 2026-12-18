<div class="hub-detail-grid">
    <section class="hub-tile hub-detail">
        <h2>{{ $danish ? 'Mine abonnementer' : 'My subscriptions' }}</h2>
        <livewire:services.widget status="active" />
        @if(!$active)
        <div class="hub-empty"><p>{{ $danish ? 'Ingen aktive abonnementer' : 'No active subscriptions' }}</p><a class="hub-cta" href="{{ url('/') }}#subscriptions">{{ $danish ? 'Se abonnementer' : 'Explore plans' }} ↗</a></div>
        @endif
        <a class="hub-product-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ↗</a>
    </section>
    <section class="hub-tile hub-detail hub-invoices"><h2>{{ __('dashboard.unpaid_invoices') }}</h2><livewire:invoices.widget :limit="3" /><a class="hub-product-link" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }} ↗</a></section>
</div>
@if($support)
<section class="hub-tile hub-detail hub-invoices"><h2>{{ __('dashboard.open_tickets') }}</h2><livewire:tickets.widget /><a class="hub-product-link" href="{{ route('tickets') }}" wire:navigate>{{ __('dashboard.view_all') }} ↗</a></section>
@endif
