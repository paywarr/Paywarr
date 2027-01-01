{{-- Paymenter's window, as a dialog: same props, classes, slots and "open". The keyboard and screen readers go into it, stay in it,
    and come back. It takes no focus from a payment provider's own field or window, and what a provider adds to the page later works. --}}
@props([
    'title' => '',
    'closable' => true,
    'closeTrigger' => '',
    'open' => false,
    'width' => 'max-w-3xl'
])
<div x-data="{
    open: {{ $open ? 'true' : 'false' }},
    from: null,
    held: [],
    init() {
        this.$watch('open', (open) => open ? this.hold() : this.release());
        if (this.open) this.$nextTick(() => this.hold());
    },
    destroy() { this.release(); },
    hold() {
        const shade = this.$refs.shade;
        if (!this.open || !shade || this.held.length) return;
        this.from = document.activeElement;
        this.held = [...document.body.children].filter((el) => el !== shade && !el.inert
            && !el.matches('script, style, template, iframe, [data-pw-notices], [x-show*=\'$store.confirmation\']')
            && !(el.querySelector('iframe') && !el.querySelector('main')));
        this.held.forEach((el) => { el.inert = true; });
        this.$nextTick(() => { if (this.held.length && !shade.contains(document.activeElement)) this.$refs.box.focus({ preventScroll: true }); });
    },
    release() {
        if (!this.held.length) return;
        this.held.forEach((el) => { el.inert = false; });
        this.held = [];
        document.activeElement?.blur();
        this.back(this.from, 8);
    },
    back(to, times) {
        // Livewire draws the button again while it answers, or switches it off for a moment: both drop the focus.
        const at = document.activeElement, call = to?.getAttribute('wire:click');
        if (to && !to.isConnected) to = call && [...document.querySelectorAll('button')].find((el) => el.getAttribute('wire:click') === call);
        if (!to || !times || (at !== document.body && at !== to && at?.checkVisibility())) return;
        to.focus({ preventScroll: true });
        setTimeout(() => this.back(to, times - 1), 250);
    },
    top() { return this.open && this.held.length && !this.$refs.shade.inert && !this.$store.confirmation?.show; },
    escape(event) { if (this.top() && !event.defaultPrevented) this.$refs.close?.querySelector('button')?.click(); },
    tab(event) {
        if (!this.top()) return;
        const box = this.$refs.box, at = document.activeElement;
        const stops = [...box.querySelectorAll('a[href], button, input, select, textarea, iframe, summary, [tabindex=\'0\']')].filter((el) => !el.disabled && el.tabIndex >= 0 && el.checkVisibility())
            // Tab stops once in a group of choices: at the chosen one, or at the first.
            .filter((el, i, all) => el.type !== 'radio' || el === (all.find((other) => other.name === el.name && other.checked) || all.find((other) => other.name === el.name)));
        const end = event.shiftKey ? stops[0] : stops.at(-1);
        const last = at === end || (at.type === 'radio' && at.name === end?.name);
        if (at !== document.body && !last && !(at === box && event.shiftKey)) return;
        event.preventDefault();
        (event.shiftKey ? stops.at(-1) : stops[0])?.focus();
    },
}" x-on:keydown.escape.window="escape($event)" x-on:keydown.tab.window="tab($event)" x-on:alpine:navigating.document="release()">
    <template x-teleport="body">
        <div x-ref="shade" class="fixed inset-0 z-30 flex items-center justify-center overflow-hidden bg-black/50"
            x-show="open">
            <!-- Modal inner -->
            <div x-ref="box" role="dialog" aria-modal="true" aria-label="{{ $title }}" tabindex="-1" class="px-6 py-4 w-full mx-2 md:mx-auto text-left bg-background-secondary rounded shadow-lg max-h-[calc(100%-theme('spacing.8'))] overflow-y-auto mb-8 mt-8 {{ $width }}" x-cloak
                x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 scale-90"
                x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-300"
                x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-90">
                <div class="flex justify-between items-center">
                    <h2 class="text-2xl font-semibold text-primary-100">{{ $title }}</h2>
                    @if ($closable)
                    <div x-ref="close">
                        @if ($closeTrigger)
                        {{-- Paymenter's windows close with a cross and no name. --}}
                        {!! preg_replace('/<button(?![^>]*aria-label)/', '<button aria-label="' . e(__('Close')) . '"', (string) $closeTrigger) !!}
                        @else
                        <button type="button" @click="open = false" class="text-primary-100" aria-label="{{ __('Close') }}">
                            <x-ri-close-fill class="size-6" />
                        </button>
                        @endif
                    </div>
                    @endif
                </div>
                <div class="mt-4">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </template>

</div>
