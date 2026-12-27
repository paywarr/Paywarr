<details class="relative" x-data="{
        shift: 0,
        fit() {
            this.shift = 0
            this.$nextTick(() => {
                const panel = this.$refs.profilePanel.getBoundingClientRect()
                this.shift = Math.max(0, 8 - panel.left) - Math.max(0, panel.right + 8 - innerWidth)
            })
        }
    }" x-on:toggle="if ($el.open) fit()" x-on:resize.window="if ($el.open) fit()"
    x-on:click.outside="$el.open = false"
    x-on:keydown.escape.stop="if ($el.open) { $el.open = false; $refs.profile.focus() }"
    x-on:livewire:navigating.window="$el.open = false">
    <summary x-ref="profile" class="list-none flex items-center justify-center size-10 rounded-lg cursor-pointer hover:bg-neutral"
        aria-label="{{ __('paywarr-theme::home.open_user_menu') }}">
        <img src="{{ auth()->user()->avatar }}" class="size-8 rounded-full border border-neutral bg-background" alt="" />
    </summary>
    <div x-ref="profilePanel" class="absolute end-0 top-full mt-2 z-50 p-2 rounded-lg border border-neutral bg-background-secondary shadow-lg"
        style="width:min(17rem,calc(100vw - 2rem));overflow-wrap:anywhere" x-bind:style="{ translate: shift + 'px' }">
        <div class="grid px-3 py-2 text-sm border-b border-neutral">
            <strong>{{ auth()->user()->name }}</strong>
            <span class="text-muted">{{ auth()->user()->email }}</span>
        </div>
        <div style="max-height:min(22rem,calc(100dvh - 15rem));overflow-y:auto">
            @foreach($accountLinks as $nav)
                <x-navigation.link :href="$nav['url']" :spa="$nav['spa'] ?? true" class="w-full"
                    :aria-current="($nav['active'] ?? false) ? 'page' : null">{{ $nav['name'] }}</x-navigation.link>
            @endforeach
        </div>
        <div class="flex items-center border-t border-neutral px-2 py-1">
            @if(count(config('settings.allowed_languages', [])) > 1)
                <span class="text-sm">{{ __('general.language') }}</span>
            @endif
            <livewire:components.locale-switch />
        </div>
        <div style="--color-error:var(--color-base)"><livewire:auth.logout /></div>
    </div>
</details>
