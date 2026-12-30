<livewire:components.cart />

<div class="items-center hidden md:flex mr-1">
    {{-- The space matters: right after @guest, Blade prints the component's name instead of drawing it. --}}
    @guest <livewire:components.locale-switch /> @endguest
    <x-theme-toggle />
</div>

@if(auth()->check())
<livewire:components.notifications />
@include('parts.nav.profile')
@else
<div class="hidden lg:flex flex-row gap-3">
    <a href="{{ route('login') }}" wire:navigate>
        <x-button.secondary>
            {{ __('auth.sign_in') }}
        </x-button.secondary>
    </a>
    @if(!config('settings.registration_disabled', false))
    <a href="{{ route('register') }}" wire:navigate>
        <x-button.primary>
            {{ __('navigation.register') }}
        </x-button.primary>
    </a>
    @endif
</div>
@endif
<button
    x-ref="menuToggle"
    @click="slideOverOpen ? closeMenu() : slideOverOpen = true"
    class="relative w-10 h-10 flex lg:hidden items-center justify-center rounded-lg hover:bg-neutral transition"
    type="button"
    x-bind:aria-expanded="slideOverOpen"
    aria-label="{{ __('paywarr-theme::home.toggle_menu') }}">

    <span
        x-show="!slideOverOpen"
        x-transition:enter="transition duration-300"
        x-transition:enter-start="opacity-0 -rotate-90 scale-75"
        x-transition:enter-end="opacity-100 rotate-0 scale-100"
        x-transition:leave="transition duration-150"
        x-transition:leave-start="opacity-100 rotate-0 scale-100"
        x-transition:leave-end="opacity-0 rotate-90 scale-75"
        class="absolute inset-0 flex items-center justify-center"
        aria-hidden="true">
        <x-ri-menu-fill class="size-5" />
    </span>

    <span
        x-show="slideOverOpen"
        x-transition:enter="transition duration-300"
        x-transition:enter-start="opacity-0 rotate-90 scale-75"
        x-transition:enter-end="opacity-100 rotate-0 scale-100"
        x-transition:leave="transition duration-150"
        x-transition:leave-start="opacity-100 rotate-0 scale-100"
        x-transition:leave-end="opacity-0 -rotate-90 scale-75"
        class="absolute inset-0 flex items-center justify-center"
        aria-hidden="true">
        <x-ri-close-fill class="size-5" />
    </span>

</button>
