{{-- The state of the menu on a phone: around parts.nav.tools (its button) and parts.nav.drawer (the menu). --}}
<div
    x-data="{
        slideOverOpen: false,
        userPanelOpen: false,
        closeMenu() {
            this.userPanelOpen = false
            this.slideOverOpen = false
        },
        hasAside: !!document.getElementById('main-aside')
    }"
    @resize.window="if (slideOverOpen && !$refs.menuToggle.getClientRects().length) closeMenu()"
    x-on:livewire:navigating.window="closeMenu()"
    @keydown.escape.window="if (userPanelOpen) { userPanelOpen = false; $refs.accountToggle.focus() } else if (slideOverOpen) { closeMenu(); $refs.menuToggle.focus() }"
    {{ $attributes }}>
    {{ $slot }}
</div>
