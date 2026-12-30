{{-- Alpine manages the timer lifetime across Livewire navigation. --}}
<div hidden data-premium-wait="{{ route('extensions.wizarr.shop-access.buy', [], false) }}"
    x-data="{
        timer: null,
        busy: false,
        init() {
            // Stop periodic requests after 30 minutes. Returning to the tab
            // still checks once, without keeping the session alive indefinitely.
            const until = Date.now() + 30 * 60 * 1000;
            this.timer = setInterval(() => {
                if (Date.now() >= until) clearInterval(this.timer);
                else this.check();
            }, 8000);
        },
        destroy() { clearInterval(this.timer) },
        async check() {
            if (document.hidden || this.busy) return;
            this.busy = true;
            const element = this.$el;
            const url = element.dataset.premiumWait;
            try {
                const response = await fetch(url + '?verification_status=1', {cache: 'no-store', redirect: 'error'});
                if (response.ok && (await response.json()).verified && element.isConnected) {
                    clearInterval(this.timer);
                    location.replace(url);
                }
            } catch {
                // A mobile browser can regain focus before the network returns.
            } finally {
                this.busy = false;
            }
        }
    }" @focus.window="check()" @pageshow.window="check()" @visibilitychange.document="check()"></div>
