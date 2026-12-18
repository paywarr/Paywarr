<header class="cn-bar is-private" data-private-navigation>
    <a class="cn-marquee-name" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-8" />{{ config('app.name') }}</a>
    <div class="cn-bar-tools">
        @unless(request()->routeIs('login'))<a class="cn-button is-small" href="{{ route('login') }}">{{ __('navigation.login') }}</a>@endunless
        <livewire:components.locale-switch />
    </div>
</header>
