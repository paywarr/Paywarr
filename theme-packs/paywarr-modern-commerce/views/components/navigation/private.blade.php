<div class="mc-nav" data-private-navigation>
    <div class="mc-line">
        <a class="mc-line-brand mc-private-name" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-8" /><strong>{{ config('app.name') }}</strong></a>
        <div class="mc-line-tools">
            @unless(request()->routeIs('login'))<a class="mc-link" href="{{ route('login') }}">{{ __('navigation.login') }}</a>@endunless
            <livewire:components.locale-switch />
        </div>
    </div>
</div>
