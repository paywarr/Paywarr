{{-- The closed shop: the picture is already there, the shop is not. --}}
<header class="nv-header" data-private-navigation>
    <div class="nv-nav">
        <a class="nv-brand" aria-label="{{ config('app.name') }}" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-8" />@if(theme('logo_display', 'logo-and-name') != 'logo-only')<span>{{ config('app.name') }}</span>@endif</a>
        <div class="nv-me">
            <livewire:components.locale-switch />
            @unless(request()->routeIs('login'))
            <a class="nv-btn is-small" href="{{ route('login') }}">{{ __('navigation.login') }}</a>
            @endunless
        </div>
    </div>
</header>
@unless(request()->routeIs('login', 'password.*'))
<div class="nv-door" aria-hidden="true"><x-picture :src="(require base_path('themes/paywarr/data/picture.php'))('art_door')" key="lake" :lazy="false" /></div>
@endunless
