{{-- The closed shop: no menu, only the house's name and the way in. --}}
<header class="pp-door" data-private-navigation>
    <a class="pp-door-brand" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-10" /><span>{{ config('app.name') }}</span></a>
    <div class="pp-door-tools">
        <livewire:components.locale-switch />
        @unless(request()->routeIs('login'))
        <a class="pp-text-link" href="{{ route('login') }}">{{ __('navigation.login') }}</a>
        @endunless
    </div>
</header>
