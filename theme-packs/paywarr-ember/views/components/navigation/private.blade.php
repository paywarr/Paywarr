{{-- The closed shop: the name, the language and the way in. --}}
<header class="em-header" data-private-navigation>
    <div class="em-top em-card">
        <div class="em-brand"><a aria-label="{{ config('app.name') }}" href="{{ route('extensions.wizarr.shop-access') }}"><x-logo class="h-8" />@if(theme('logo_display', 'logo-and-name') != 'logo-only')<span>{{ config('app.name') }}</span>@endif</a></div>
        <div class="em-tools">
            <livewire:components.locale-switch />
            @unless(request()->routeIs('login'))<a class="em-btn is-quiet is-small" href="{{ route('login') }}">{{ __('navigation.login') }}</a>@endunless
        </div>
    </div>
</header>
