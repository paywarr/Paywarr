<style>html:has([data-paywarr-menu-open="true"]) { overflow: hidden; }</style>
<nav class="hub-topnav w-full px-4 lg:px-8 bg-background-secondary border-b border-neutral md:h-16 flex md:flex-row flex-col justify-between fixed top-0 z-20">
    @php(extract((require base_path('themes/paywarr/data/navigation.php'))()))
    <x-navigation.scope class="relative z-50 w-full h-auto">
        <div
            class="flex flex-row items-center justify-between h-16"
            :class="hasAside ? 'w-full' : 'container'">

            <div class="flex flex-row items-center">
                @include('parts.nav.brand')
                @include('parts.nav.links')
            </div>

            <div class="flex flex-row items-center">
                @include('parts.nav.tools')
            </div>
        </div>
        @include('parts.nav.drawer')
    </x-navigation.scope>
</nav>
