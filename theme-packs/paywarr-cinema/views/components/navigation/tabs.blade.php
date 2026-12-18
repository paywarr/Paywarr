{{-- Within reach of a thumb: the four pages a member opens most. --}}
<nav class="cn-tabs" aria-label="{{ __('navigation.account') }}">
    @foreach(['dashboard' => ['ri-home-5-line', __('navigation.dashboard')], 'services' => ['ri-ticket-2-line', __('services.services')], 'invoices' => ['ri-bill-line', __('navigation.invoices')], 'account' => ['ri-user-line', __('navigation.account')]] as $route => [$icon, $name])
    <a href="{{ route($route) }}" wire:navigate @if(request()->routeIs($route, "$route.*")) aria-current="page" @endif><x-dynamic-component :component="$icon" aria-hidden="true" /><span>{{ $name }}</span></a>
    @endforeach
</nav>
