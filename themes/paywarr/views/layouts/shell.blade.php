{{-- What surrounds every page: navigation, the page itself, the footer and the messages. A design has its own. --}}
@if($privateGuest)
    <x-navigation.private />
@else
    <x-navigation />
@endif
<div class="w-full flex flex-grow">
    @if (!$privateGuest && isset($sidebar) && $sidebar)
    <x-navigation.sidebar title="$title" />
    @endif
    <div class="{{ (isset($sidebar) && $sidebar) ? 'md:ml-64 rtl:ml-0 rtl:md:mr-64' : '' }} flex flex-col flex-grow overflow-auto">
        <main class="mt-16 grow">
            @include('parts.layout.content')
        </main>
        <x-notification />
        <x-confirmation />
        <div class="flex">
            <x-navigation.footer />
        </div>
    </div>
    <x-impersonating />
</div>
