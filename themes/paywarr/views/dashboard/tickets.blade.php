@if($support)
<section class="hub-tile hub-detail hub-invoices"><h2>{{ __('dashboard.open_tickets') }}</h2><livewire:tickets.widget /><a class="hub-product-link" href="{{ route('tickets') }}" wire:navigate>{{ __('dashboard.view_all') }} ↗</a></section>
@endif
