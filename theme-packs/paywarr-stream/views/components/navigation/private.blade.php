<header class="sx-top is-private" data-private-navigation>
    <div class="sx-top-inner">
        <a class="sx-brand" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-7" /><span>{{ config('app.name') }}</span></a>
        <div class="sx-tools">
            <livewire:components.locale-switch />
            @unless(request()->routeIs('login'))<a class="sx-btn is-glass" href="{{ route('login') }}">{{ __('navigation.login') }}</a>@endunless
        </div>
    </div>
</header>
