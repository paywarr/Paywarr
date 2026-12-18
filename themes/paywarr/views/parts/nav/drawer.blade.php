<template x-teleport="body">
    <div
        x-show="slideOverOpen"
        data-paywarr-menu
        :data-paywarr-menu-open="slideOverOpen"
        x-cloak
        class="fixed left-0 right-0 top-16 w-full z-[99]"
        style="top:var(--pw-header,4rem);height:calc(100dvh - var(--pw-header,4rem));"
        aria-modal="true"
        tabindex="-1">
        <div
            x-show="slideOverOpen"
            @click.away="closeMenu()"
            x-transition.opacity.duration.300ms
            class="absolute inset-0 bg-background-secondary border-t border-neutral shadow-lg overflow-y-auto flex flex-col">

            <div class="flex flex-col h-full p-4">
                <div class="flex-1 min-h-0 overflow-y-auto">
                    <x-navigation.sidebar-links />
                </div>
                <div class="mt-5">
                    @if(auth()->check())

                    <div
                        x-cloak
                        class="relative">

                        <button x-ref="accountToggle" @click="userPanelOpen = true; $nextTick(() => $refs.accountSheet.focus())" style="max-width:100%;overflow-wrap:anywhere" type="button" x-bind:aria-expanded="userPanelOpen" aria-label="{{ __('paywarr-theme::home.open_user_menu') }}" class="flex gap-4 items-center justify-start">
                            <img src="{{ auth()->user()->avatar }}" class="size-10 rounded-full border border-neutral bg-background" alt="avatar" />
                            <div class="flex flex-col items-start gap-0.5" style="min-width:0">
                                <span class="font-bold text-md">{{ auth()->user()->name }}</span>
                                <span class="text-sm text-base/70">{{ auth()->user()->email }}</span>
                            </div>
                        </button>

                        <div
                            x-show="userPanelOpen"
                            x-transition:enter="transition-opacity ease-out duration-300"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-60"
                            x-transition:leave="transition-opacity ease-in duration-200"
                            x-transition:leave-start="opacity-60"
                            x-transition:leave-end="opacity-0"
                            @click="userPanelOpen=false"
                            class="fixed inset-0 bg-primary/5 backdrop-blur-xs z-40"
                            style="pointer-events: auto"></div>

                        <div
                            x-show="userPanelOpen"
                            x-transition:enter="transition transform ease-out duration-300"
                            x-transition:enter-start="translate-y-full opacity-0"
                            x-transition:enter-end="translate-y-0 opacity-100"
                            x-transition:leave="transition transform ease-in duration-200"
                            x-transition:leave-start="translate-y-0 opacity-100"
                            x-transition:leave-end="translate-y-full opacity-0"
                            class="fixed bottom-0 left-0 right-0 z-50 mx-auto w-full"
                            x-ref="accountSheet"
                            role="dialog"
                            aria-label="{{ __('paywarr-theme::home.open_user_menu') }}"
                            style="pointer-events:auto;max-height:100dvh;overflow-y:auto;overscroll-behavior:contain;overflow-wrap:anywhere"
                            @click.away="userPanelOpen = false"
                            tabindex="-1"
                            aria-modal="true">
                            <div class="bg-background-secondary shadow-lg rounded-t-2xl border border-neutral p-6">
                                <button type="button" class="mb-4" style="min-height:44px" @click="userPanelOpen = false; $refs.accountToggle.focus()">{{ __('paywarr-theme::home.back_to_menu') }}</button>
                                <div class="flex gap-4 items-center justify-start">
                                    <img src="{{ auth()->user()->avatar }}" class="size-12 rounded-full border border-neutral bg-background" alt="avatar" />
                                    <div class="flex flex-col gap-0.5">
                                        <span class="font-bold text-lg">{{ auth()->user()->name }}</span>
                                        <span class="text-sm text-base/70">{{ auth()->user()->email }}</span>
                                    </div>
                                </div>
                                <div class="h-px w-full bg-neutral my-6"></div>
                                <div class="mt-4 flex flex-col gap-2 w-full">
                                    @foreach ($accountLinks as $nav)
                                    <x-navigation.link :href="$nav['url']" :spa="isset($nav['spa']) ? $nav['spa'] : true">
                                        {{ $nav['name'] }}
                                    </x-navigation.link>
                                    @endforeach
                                    <livewire:auth.logout />
                                </div>
                            </div>
                        </div>
                    </div>

                    @else
                    <div class="flex flex-col gap-3 mb-3">
                        @if(!config('settings.registration_disabled', false))
                        <a href="{{ route('register') }}" wire:navigate>
                            <x-button.primary>
                                {{ __('navigation.register') }}
                            </x-button.primary>
                        </a>
                        @endif
                        <a href="{{ route('login') }}" wire:navigate>
                            <x-button.secondary>
                                {{ __('navigation.login') }}
                            </x-button.secondary>
                        </a>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</template>
