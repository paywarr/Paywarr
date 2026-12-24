{{-- The closed shop: the name, the language and the way in. --}}
<header class="nv-header" data-private-navigation>
    <div class="nv-top">
        <a class="nv-brand" aria-label="{{ config('app.name') }}" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-8" />@if(theme('logo_display', 'logo-and-name') != 'logo-only')<span>{{ config('app.name') }}</span>@endif</a>
        <div class="nv-me">
            <livewire:components.locale-switch />
            @unless(request()->routeIs('login'))
            <a class="nv-btn is-small is-quiet" href="{{ route('login') }}">{{ __('navigation.login') }}</a>
            @endunless
        </div>
    </div>
</header>
