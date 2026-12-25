{{-- The closed shop: the name, the language and the way in. --}}
<header class="jd-guide" data-private-navigation>
    <div class="jd-bar">
        <a class="jd-brand" aria-label="{{ config('app.name') }}" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-8" />@if(theme('logo_display', 'logo-and-name') != 'logo-only')<span>{{ config('app.name') }}</span>@endif</a>
        <nav class="jd-tools">
            <livewire:components.locale-switch />
            @unless(request()->routeIs('login'))
            <a class="jd-btn is-small is-alt" href="{{ route('login') }}">{{ __('navigation.login') }}</a>
            @endunless
        </nav>
    </div>
</header>
