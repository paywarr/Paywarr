{{-- Paymenter's short messages, over the whole width of a phone and read aloud. They are in the body, outside what a window holds back
    (components/modal), so a payment that fails in a window can say so. Here too: after a form was sent, the cursor goes to the first wrong field. --}}
<div x-data="{
    sent: false,
    off: null,
    init() {
        this.off = window.Livewire?.hook('commit', ({ component, succeed }) => succeed(() => {
            if (!this.sent || !component.el.contains(this.sent)) return;
            this.sent = false;
            setTimeout(() => {
                if (!document.activeElement?.matches('[aria-invalid=true]')) component.el.querySelector('[aria-invalid=true]')?.focus();
            }, 50);
        }));
    },
    destroy() { this.off?.(); },
}" x-on:submit.document.capture="sent = $event.target">
    <template x-teleport="body">
        <div data-pw-notices role="status" aria-live="polite" class="fixed flex flex-col gap-2 pointer-events-none"
            style="z-index:70;top:calc(12px + env(safe-area-inset-top));inset-inline:12px;margin-inline:auto;max-width:28rem">
            <template x-for="notification in $store.notifications.notifications" :key="notification.id">
                <div x-show="notification.show" x-transition.opacity.duration.200ms x-on:click="$store.notifications.removeNotification(notification.id)"
                    class="flex items-center gap-3 text-base bg-background-secondary border border-neutral rounded-md shadow-lg cursor-pointer"
                    style="min-height:48px;padding:8px 16px;pointer-events:auto" x-bind:style="{ borderInlineStart: '4px solid hsl(var(--color-' + (notification.type === 'success' ? 'success' : 'error') + '))' }">
                    <span class="shrink-0" x-bind:style="{ color: 'hsl(var(--color-' + (notification.type === 'success' ? 'success' : 'error') + '))' }">
                        <x-ri-checkbox-circle-fill x-show="notification.type === 'success'" class="size-5" aria-hidden="true" />
                        <x-ri-error-warning-fill x-show="notification.type !== 'success'" class="size-5" aria-hidden="true" />
                    </span>
                    <p x-text="notification.message"></p>
                </div>
            </template>
        </div>
    </template>
</div>
