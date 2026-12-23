{{-- The closed shop: no menu, only the house's name and the way in. --}}
<header class="mr-door" data-private-navigation>
    <a class="mr-door-brand" aria-label="{{ config('app.name') }}" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-10" /><span>{{ config('app.name') }}</span></a>
    <div class="mr-door-tools">
        <livewire:components.locale-switch />
        @unless(request()->routeIs('login'))
        <a class="mr-text-link" href="{{ route('login') }}">{{ __('navigation.login') }}</a>
        @endunless
    </div>
</header>
