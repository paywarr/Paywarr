<div class="bn-nav" data-private-navigation>
    <div class="bn-top">
        <a class="bn-name" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-8" /> <span>{{ config('app.name') }}</span></a>
        <div class="bn-top-tools"><livewire:components.locale-switch />@unless(request()->routeIs('login'))<a class="bn-button" href="{{ route('login') }}">{{ __('navigation.login') }}</a>@endunless</div>
    </div>
</div>
