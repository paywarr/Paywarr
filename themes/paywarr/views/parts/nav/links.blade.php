<div class="hub-top-links md:flex hidden flex-row ml-6">
    @if(auth()->check())
    <x-navigation.link :href="route('dashboard')" class="flex items-center p-3 hub-duplicate-top" :spa="true">
        {{ __('navigation.dashboard') }}
    </x-navigation.link>
    @endif
    @foreach ($topLinks as $nav)
    @if (isset($nav['children']) && count($nav['children']) > 0)
    <div class="relative">
        <x-dropdown>
            <x-slot:trigger>
                <div class="flex flex-col">
                    <span class="flex flex-row items-center p-3 text-sm font-semibold whitespace-nowrap text-base hover:text-base/80">
                        {{ $nav['name'] }}
                    </span>
                </div>
            </x-slot:trigger>
            <x-slot:content>
                @foreach ($nav['children'] as $child)
                <x-navigation.link
                    :href="$child['url']"
                    :spa="$child['spa'] ?? true">
                    {{ $child['name'] }}
                </x-navigation.link>
                @endforeach
            </x-slot:content>
        </x-dropdown>
    </div>
    @else
    <x-navigation.link
        :href="$nav['url']"
        :spa="isset($nav['spa']) ? $nav['spa'] : true"
        class="flex items-center p-3 {{ in_array(rtrim($nav['url'] ?? '', '/'), $dashboardUrls, true) ? 'hub-duplicate-top' : '' }}">
        {{ $nav['name'] }}
    </x-navigation.link>
    @endif
    {{-- @if($nav['separator'])
    <div class="h-px w-full bg-neutral"></div>
    @endif --}}
    @endforeach

</div>
