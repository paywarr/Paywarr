<section class="hub-tile hub-detail">
    <h2>{{ $danish ? 'Mine abonnementer' : 'My subscriptions' }}</h2>
    <livewire:services.widget status="active" />
    @if(!$active)
    <div class="hub-empty"><p>{{ $danish ? 'Ingen aktive abonnementer' : 'No active subscriptions' }}</p><a class="hub-cta" href="{{ url('/') }}#subscriptions">{{ $danish ? 'Se abonnementer' : 'Explore plans' }} ↗</a></div>
    @endif
    <a class="hub-product-link" href="{{ route('services') }}" wire:navigate>{{ __('dashboard.view_all') }} ↗</a>
</section>
