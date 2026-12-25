{{-- The closed shop: its name, the language and the way in. --}}
<header class="cr-top" data-private-navigation>
    <div class="cr-wrap">
        <div class="cr-brand">
            <a href="{{ route('extensions.wizarr.shop-access') }}" aria-label="{{ config('app.name') }}"><x-logo class="h-8" />@if(theme('logo_display', 'logo-and-name') != 'logo-only')<span>{{ config('app.name') }}</span>@endif</a>
        </div>
        <div class="cr-tools">
            <livewire:components.locale-switch />
            @if(!request()->routeIs('login'))<a class="cr-btn cr-sm" href="{{ route('login') }}">{{ __('navigation.login') }}</a>@endif
        </div>
    </div>
</header>
