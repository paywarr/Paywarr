{{-- A dock for the thumb, as in a streaming app: home, services, invoices, account. --}}
<nav class="sx-dock" aria-label="{{ __('navigation.account') }}">
    @foreach(['dashboard' => ['ri-home-4-line', __('navigation.dashboard')], 'services' => ['ri-play-circle-line', __('services.services')], 'invoices' => ['ri-wallet-3-line', __('navigation.invoices')], 'account' => ['ri-user-3-line', __('navigation.account')]] as $route => [$icon, $name])
    <a href="{{ route($route) }}" wire:navigate @if(request()->routeIs($route, "$route.*")) aria-current="page" @endif><x-dynamic-component :component="$icon" aria-hidden="true" /><span>{{ $name }}</span></a>
    @endforeach
</nav>
