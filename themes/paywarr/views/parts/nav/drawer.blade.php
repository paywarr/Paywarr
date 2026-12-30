<template x-teleport="body">
    <div x-show="slideOverOpen" data-paywarr-menu :data-paywarr-menu-open="slideOverOpen" x-cloak
        class="fixed inset-x-0 w-full z-[99]" style="top:var(--pw-header,4rem);height:calc(100dvh - var(--pw-header,4rem));">
        <nav x-show="slideOverOpen" @click.away="closeMenu()" x-transition.opacity.duration.150ms
            aria-label="{{ __('paywarr-theme::overview.places.menu') }}"
            class="absolute inset-0 bg-background-secondary border-t border-neutral shadow-lg overflow-y-auto p-4">
            @auth
                @php($memberMenu = (require base_path('themes/paywarr/data/places.php'))())
                @foreach($memberMenu['places'] as $place)
                    <div class="mb-2 border-b border-neutral pb-2">
                        <x-navigation.link :href="$place['url']" :spa="$place['spa']" class="w-full font-semibold"
                            :aria-current="$place['active'] ? 'page' : null">
                            <x-dynamic-component :component="$place['icon']" class="size-5" aria-hidden="true" />
                            {{ $place['name'] }}<x-navigation.count :link="$place" />
                        </x-navigation.link>
                        @foreach($place['links'] as $child)
                            <x-navigation.link :href="$child['url']" :spa="$child['spa'] ?? true" class="ms-5"
                                :aria-current="($child['active'] ?? false) ? 'page' : null">
                                {{ $child['name'] }}<x-navigation.count :link="$child" />
                            </x-navigation.link>
                        @endforeach
                    </div>
                @endforeach
                @foreach($memberMenu['rest'] as $child)
                    <x-navigation.link :href="$child['url']" :spa="$child['spa'] ?? true">{{ $child['name'] }}</x-navigation.link>
                @endforeach
                <div class="mt-2 md:hidden"><x-theme-toggle /></div>
            @else
                <x-navigation.sidebar-links />
                <div class="flex flex-col gap-3 my-3">
                    @if(!config('settings.registration_disabled', false))
                        <a href="{{ route('register') }}" wire:navigate><x-button.primary>{{ __('navigation.register') }}</x-button.primary></a>
                    @endif
                    <a href="{{ route('login') }}" wire:navigate><x-button.secondary>{{ __('auth.sign_in') }}</x-button.secondary></a>
                </div>
            @endauth
        </nav>
    </div>
</template>
