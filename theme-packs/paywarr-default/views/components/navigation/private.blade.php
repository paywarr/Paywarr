{{-- A closed shop: whose it is, and the way in. --}}
<header class="pd-top is-door" data-private-navigation>
    <a class="pd-door" href="{{ route('extensions.wizarr.shop-access') }}" aria-label="{{ config('app.name') }}"><x-logo class="h-8" /><b>{{ config('app.name') }}</b></a>
    <div class="pd-tools">
        <livewire:components.locale-switch />
        <x-theme-toggle />
        @unless(request()->routeIs('login'))<a class="pd-btn" href="{{ route('login') }}">{{ __('navigation.login') }}</a>@endunless
    </div>
</header>
