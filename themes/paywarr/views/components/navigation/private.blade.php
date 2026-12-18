{{-- The top of a closed shop, for a guest: only the way in. --}}
<nav class="hub-topnav w-full px-4 lg:px-8 bg-background-secondary border-b border-neutral h-16 flex items-center justify-between fixed top-0 z-20" data-private-navigation>
    <a href="{{ route('extensions.wizarr.shop-access') }}" class="flex items-center h-10 gap-2">
        <x-logo class="h-8" />
        @if(theme('logo_display', 'logo-and-name') != 'logo-only')
            <span class="text-xl font-bold">{{ config('app.name') }}</span>
        @endif
    </a>
    <div class="flex items-center gap-2">
        <livewire:components.locale-switch />
        @unless(request()->routeIs('login'))
            <a class="text-primary font-semibold" href="{{ route('login') }}">{{ __('navigation.login') }}</a>
        @endunless
    </div>
</nav>
